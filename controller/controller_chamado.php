<?php

namespace Controller;

use Model\ModelChamado;
use Model\ModelMensagem;
use Model\ModelUsuario;
use Persistencia\PersistenciaChamado;
use Persistencia\PersistenciaLoja;
use Persistencia\PersistenciaMensagem;
use Persistencia\PersistenciaPedido;
use Utils\Ambiente;
use Utils\DateUtils;
use Utils\HttpStatus;
use Utils\Validate;

/**
 * Atendimento do cliente logado (E58, funcionalidade isolada): abrir chamado (protocolo e e-mail de confirmação imediata, com o
 * prazo de resposta de 5 dias corridos), listar, detalhar, responder e encerrar. Só o dono vê o chamado (de outro cliente ou
 * inexistente = 404). Texto puro: quem exibe escapa. Até 5 chamados não encerrados e 20 mensagens do cliente por chamado.
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class ControllerChamado extends ControllerPadrao {

    const MENSAGEM_NAO_ENCONTRADO = "Chamado não encontrado.";
    const MENSAGEM_PEDIDO_NAO_ENCONTRADO = "Pedido não encontrado.";
    const MENSAGEM_LIMITE_ABERTOS = "Você já tem 5 chamados em aberto. Aguarde a resposta ou encerre um deles para abrir outro.";
    const MENSAGEM_LIMITE_MENSAGENS = "Este chamado chegou ao limite de 20 mensagens suas. Encerre-o e abra um novo chamado.";
    const MENSAGEM_REABRIR = "Este chamado foi encerrado há mais de 7 dias. Abra um novo chamado.";
    const MENSAGEM_ENCERRADO_LOJA = "Este chamado está encerrado. O cliente pode reabri-lo respondendo em até 7 dias.";
    const MENSAGEM_MUDOU = "O chamado mudou; atualize a tela.";
    const TENTATIVAS_PROTOCOLO = 5;

    /**
     * POST (assunto, categoria 1 a 5, id_pedido?, texto): abre o chamado do cliente logado. O pedido, se informado, precisa ser
     * do próprio cliente (senão 404). Numa transação grava o chamado (protocolo sorteado), a primeira mensagem, o prazo de 5 dias e o
     * e-mail de confirmação, que sai depois da resposta. Responde 201 com o chamado e as mensagens.
     */
    public function abrir() {
        $assunto = $this->getTexto("assunto");
        $categoria = $this->getInteiro("categoria");
        $idPedido = $this->getInteiro("id_pedido");
        $texto = $this->lerTexto();

        $validate = new Validate();
        $validate->required("assunto", $assunto)->max("assunto", $assunto, ModelChamado::TAMANHO_ASSUNTO);
        if (!ModelChamado::isCategoriaValida($categoria)) {
            $validate->addError("categoria", "Escolha uma categoria.");
        }
        $validate->required("texto", $texto)->max("texto", $texto, ModelMensagem::TAMANHO_TEXTO);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $usuario = self::getUsuarioLogado();
        $idUsuario = (int) $usuario->getId();
        $pedidoInformado = $this->getRequest()->getParametro("id_pedido");
        if ($pedidoInformado !== null && $pedidoInformado !== "") {
            $persistenciaPedido = new PersistenciaPedido();
            $pedido = null;
            if ($idPedido !== null && $idPedido > 0) {
                $pedido = $persistenciaPedido->getByUsuarioId($idUsuario, $idPedido);
            }
            if ($pedido === null) {
                if ($persistenciaPedido->isErro()) {
                    $this->responderErroInterno();
                    return;
                }
                $this->responderNaoEncontrado(self::MENSAGEM_PEDIDO_NAO_ENCONTRADO);
                return;
            }
        } else {
            $idPedido = null;
        }

        $persistenciaLoja = new PersistenciaLoja();
        $nomeLoja = $persistenciaLoja->getPublicaOuPadrao()->getNome();
        $persistencia = new PersistenciaChamado();
        $limite = false;
        $chamado = null;
        $notificacao = null;
        $gravou = $this->emTransacao(function () use ($persistencia, $idUsuario, $idPedido, $assunto, $categoria, $texto, $usuario, $nomeLoja, &$limite, &$chamado, &$notificacao) {
            if (!$persistencia->bloquearUsuario($idUsuario)) {
                return false;
            }
            $abertos = $persistencia->contarAbertos($idUsuario);
            if ($abertos === null) {
                return false;
            }
            if ($abertos >= ModelChamado::LIMITE_ABERTOS) {
                $limite = true;
                return false;
            }

            $novo = new ModelChamado();
            $novo->setIdUsuario($idUsuario);
            $novo->setIdPedido($idPedido);
            $novo->setAssunto($assunto);
            $novo->setCategoria($categoria);
            $novo->setSituacao(ModelChamado::SITUACAO_AGUARDANDO_LOJA);
            $novo->setPrazoEm(DateUtils::currentDateTimeMaisMinutos(ModelChamado::PRAZO_RESPOSTA_DIAS * 24 * 60));
            $gravado = false;
            for ($sorteio = 1; $sorteio <= self::TENTATIVAS_PROTOCOLO && !$gravado; $sorteio++) {
                $novo->setProtocolo(ModelChamado::gerarProtocolo());
                $gravado = $persistencia->insere($novo) !== null;
                if (!$gravado && !$persistencia->isDuplicidade()) {
                    return false;
                }
            }
            if (!$gravado) {
                return false;
            }
            if (!$this->gravarMensagem($novo->getId(), $idUsuario, $texto)) {
                return false;
            }
            $controllerNotificacao = new ControllerNotificacao();
            $notificacao = $controllerNotificacao->registrarAtendimento($novo, $usuario->getEmail(), $nomeLoja);
            if ($notificacao === null) {
                return false;
            }
            $chamado = $novo;
            return true;
        });

        if ($limite) {
            $validate->addError("chamado", self::MENSAGEM_LIMITE_ABERTOS);
            $this->responderErroValidacao($validate);
            return;
        }
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $completo = $this->getCompleto($idUsuario, $chamado->getId());
        if ($completo === null) {
            $this->responderErroInterno();
        } else {
            $this->responderCriado($completo);
        }
        Ambiente::encerrarResposta();
        $controllerNotificacao = new ControllerNotificacao();
        $controllerNotificacao->enviar($notificacao);
    }

    /**
     * GET: os chamados do cliente logado, o de atividade mais recente primeiro, sem as mensagens.
     */
    public function listar() {
        $persistencia = new PersistenciaChamado();
        $chamados = $persistencia->getByUsuario($this->getIdUsuarioLogado());
        if ($chamados === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($chamados);
    }

    /**
     * GET ?id=N: um chamado do cliente logado com as mensagens em ordem; de outro cliente ou inexistente = 404.
     */
    public function detalhe() {
        $id = $this->getQueryInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
            return;
        }
        $chamado = $this->getCompleto($this->getIdUsuarioLogado(), $id);
        if ($chamado === null) {
            if ($this->erroLeitura) {
                $this->responderErroInterno();
                return;
            }
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
            return;
        }
        $this->responderSucesso($chamado);
    }

    /**
     * POST (id, texto): o cliente manda nova mensagem. O chamado volta a "aguardando a loja" com novo prazo de 5 dias (o encerrado
     * reabre, se foi há até 7 dias; senão 422). Trava o chamado e muda a situação por UPDATE condicional. Até 20 mensagens do cliente.
     */
    public function responder() {
        $id = $this->getInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
            return;
        }
        $texto = $this->lerTexto();
        $validate = new Validate();
        $validate->required("texto", $texto)->max("texto", $texto, ModelMensagem::TAMANHO_TEXTO);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $idUsuario = (int) $this->getIdUsuarioLogado();
        $persistencia = new PersistenciaChamado();
        $naoEncontrado = false;
        $mudou = false;
        $gravou = $this->emTransacao(function () use ($persistencia, $idUsuario, $id, $texto, $validate, &$naoEncontrado, &$mudou) {
            // Mesma ordem do abrir: usuário primeiro, depois o chamado; o limite de abertos vale na reabertura.
            if (!$persistencia->bloquearUsuario($idUsuario)) {
                return false;
            }
            $chamado = $persistencia->bloquearPorUsuarioId($idUsuario, $id);
            if ($chamado === null) {
                $naoEncontrado = !$persistencia->isErro();
                return false;
            }
            if (!$chamado->isReabrivel()) {
                $validate->addError("chamado", self::MENSAGEM_REABRIR);
                return false;
            }
            if ($chamado->isEncerrado()) {
                $abertos = $persistencia->contarAbertos($idUsuario);
                if ($abertos === null) {
                    return false;
                }
                if ($abertos >= ModelChamado::LIMITE_ABERTOS) {
                    $validate->addError("chamado", self::MENSAGEM_LIMITE_ABERTOS);
                    return false;
                }
            }
            $persistenciaMensagem = new PersistenciaMensagem();
            $enviadas = $persistenciaMensagem->contarDoCliente($id);
            if ($enviadas === null) {
                return false;
            }
            if ($enviadas >= ModelChamado::LIMITE_MENSAGENS_CLIENTE) {
                $validate->addError("texto", self::MENSAGEM_LIMITE_MENSAGENS);
                return false;
            }
            if (!$this->gravarMensagem($id, $idUsuario, $texto)) {
                return false;
            }
            $linhas = $persistencia->aguardarLoja($id, $chamado->getSituacao());
            if ($linhas !== 1) {
                $mudou = $linhas === 0;
                return false;
            }
            return true;
        });

        if ($naoEncontrado) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
            return;
        }
        if (!$gravou) {
            if (!$validate->check()) {
                $this->responderErroValidacao($validate);
                return;
            }
            if ($mudou) {
                $this->responderErro(self::MENSAGEM_MUDOU, HttpStatus::CONFLICT);
                return;
            }
            $this->responderErroInterno();
            return;
        }
        $completo = $this->getCompleto($idUsuario, $id);
        if ($completo === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($completo);
    }

    /**
     * POST (id): o cliente encerra o chamado (grava a hora do encerramento). Já encerrado = 204, sem mudar nada.
     */
    public function encerrar() {
        $id = $this->getInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
            return;
        }
        $idUsuario = (int) $this->getIdUsuarioLogado();
        $persistencia = new PersistenciaChamado();
        $naoEncontrado = false;
        $gravou = $this->emTransacao(function () use ($persistencia, $idUsuario, $id, &$naoEncontrado) {
            $chamado = $persistencia->bloquearPorUsuarioId($idUsuario, $id);
            if ($chamado === null) {
                $naoEncontrado = !$persistencia->isErro();
                return false;
            }
            if ($chamado->isEncerrado()) {
                return true;
            }
            return $persistencia->encerrar($id, $chamado->getSituacao()) === 1;
        });

        if ($naoEncontrado) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
            return;
        }
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSemConteudo();
    }

    /**
     * Painel, GET: lista paginada no servidor (pagina, por_pagina, busca por protocolo, assunto, nome ou e-mail do cliente, ordem,
     * direcao). Filtros: situacao 1 a 3 (outro valor = 422) e vencido=1 (aguardando a loja com o prazo passado).
     */
    public function listarPainel() {
        $pagina = $this->lerPagina(PersistenciaChamado::ORDENS);
        if ($pagina === null) {
            return;
        }
        $situacao = null;
        if ($this->getQueryTexto("situacao") !== null) {
            $situacao = $this->getQueryInteiro("situacao");
            if ($situacao === null || !isset(ModelChamado::SITUACOES[$situacao])) {
                $this->responderErro("Situação inválida.", HttpStatus::UNPROCESSABLE_ENTITY);
                return;
            }
        }
        $vencido = $this->getQueryInteiro("vencido") === 1;
        $persistencia = new PersistenciaChamado();
        $chamados = $persistencia->getPagina($pagina, $situacao, $vencido);
        if ($chamados === null) {
            $this->responderErroInterno();
            return;
        }
        foreach ($chamados as $chamado) {
            $chamado->setPainel(true);
        }
        $this->responderPagina($chamados, $pagina);
    }

    /**
     * Painel, GET ?id=N: o chamado de qualquer cliente com as mensagens (a da loja leva o nome do administrador); 404 se não existe.
     */
    public function detalharPainel() {
        $id = $this->getQueryInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
            return;
        }
        $this->responderDetalhePainel($id, HttpStatus::OK);
    }

    /**
     * Painel, POST (id, texto): a loja responde. Trava o chamado, grava a mensagem com o administrador como autor, passa a
     * "respondido" por UPDATE condicional (sem prazo, com a hora da resposta) e grava o e-mail de aviso ao cliente (evento
     * atendimento, só com o link), tudo na mesma transação; o envio sai depois da resposta. Chamado encerrado = 422: a loja não
     * reabre, só o cliente (respondendo em até 7 dias). Outra pessoa mexeu antes = 409.
     */
    public function responderPainel() {
        $id = $this->getInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
            return;
        }
        $texto = $this->lerTexto();
        $validate = new Validate();
        $validate->required("texto", $texto)->max("texto", $texto, ModelMensagem::TAMANHO_TEXTO);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $idAdmin = (int) $this->getIdUsuarioLogado();
        $persistenciaLoja = new PersistenciaLoja();
        $nomeLoja = $persistenciaLoja->getPublicaOuPadrao()->getNome();
        $persistencia = new PersistenciaChamado();
        $naoEncontrado = false;
        $mudou = false;
        $notificacao = null;
        $gravou = $this->emTransacao(function () use ($persistencia, $idAdmin, $id, $texto, $nomeLoja, $validate, &$naoEncontrado, &$mudou, &$notificacao) {
            $chamado = $persistencia->bloquearPorId($id);
            if ($chamado === null) {
                $naoEncontrado = !$persistencia->isErro();
                return false;
            }
            if ($chamado->isEncerrado()) {
                $validate->addError("chamado", self::MENSAGEM_ENCERRADO_LOJA);
                return false;
            }
            $completo = $persistencia->getPainelPorId($id);
            if ($completo === null) {
                return false;
            }
            if (!$this->gravarMensagem($id, $idAdmin, $texto)) {
                return false;
            }
            $linhas = $persistencia->responderLoja($id, $chamado->getSituacao());
            if ($linhas !== 1) {
                $mudou = $linhas === 0;
                return false;
            }
            // Conta excluída (e-mail anonimizado) não recebe aviso.
            if (substr((string) $completo->getEmail(), -strlen("@" . ModelUsuario::DOMINIO_EXCLUIDO)) !== "@" . ModelUsuario::DOMINIO_EXCLUIDO) {
                $controllerNotificacao = new ControllerNotificacao();
                $notificacao = $controllerNotificacao->registrarRespostaAtendimento($completo, $completo->getEmail(), $nomeLoja);
                if ($notificacao === null) {
                    return false;
                }
            }
            return true;
        });

        if ($naoEncontrado) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
            return;
        }
        if (!$gravou) {
            if (!$validate->check()) {
                $this->responderErroValidacao($validate);
                return;
            }
            if ($mudou) {
                $this->responderErro(self::MENSAGEM_MUDOU, HttpStatus::CONFLICT);
                return;
            }
            $this->responderErroInterno();
            return;
        }
        $this->responderDetalhePainel($id, HttpStatus::OK);
        if ($notificacao !== null) {
            Ambiente::encerrarResposta();
            $controllerNotificacao = new ControllerNotificacao();
            $controllerNotificacao->enviar($notificacao);
        }
    }

    /**
     * Painel, POST (id): a loja encerra o chamado. Já encerrado = 204, sem mudar nada; inexistente = 404. Responde o 204.
     */
    public function encerrarPainel() {
        $id = $this->getInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
            return;
        }
        $persistencia = new PersistenciaChamado();
        $naoEncontrado = false;
        $gravou = $this->emTransacao(function () use ($persistencia, $id, &$naoEncontrado) {
            $chamado = $persistencia->bloquearPorId($id);
            if ($chamado === null) {
                $naoEncontrado = !$persistencia->isErro();
                return false;
            }
            if ($chamado->isEncerrado()) {
                return true;
            }
            return $persistencia->encerrar($id, $chamado->getSituacao()) === 1;
        });

        if ($naoEncontrado) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
            return;
        }
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSemConteudo();
    }

    /**
     * Painel, GET (Visão geral): os chamados aguardando a loja com o prazo vencido ou que vence em até 1 dia, do mais urgente,
     * no formato resumido do painel, numa consulta só.
     */
    public function alertasPainel() {
        $persistencia = new PersistenciaChamado();
        $chamados = $persistencia->getUrgentes();
        if ($chamados === null) {
            $this->responderErroInterno();
            return;
        }
        foreach ($chamados as $chamado) {
            $chamado->setPainel(true);
        }
        $this->responderSucesso($chamados);
    }

    /**
     * Responde o chamado do painel com as mensagens (autor da loja com o nome do administrador).
     */
    private function responderDetalhePainel($id, $status) {
        $persistencia = new PersistenciaChamado();
        $chamado = $persistencia->getPainelPorId($id);
        if ($chamado === null) {
            if ($persistencia->isErro()) {
                $this->responderErroInterno();
            } else {
                $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
            }
            return;
        }
        $persistenciaMensagem = new PersistenciaMensagem();
        $mensagens = $persistenciaMensagem->getByChamado($id);
        if ($mensagens === null) {
            $this->responderErroInterno();
            return;
        }
        foreach ($mensagens as $mensagem) {
            $mensagem->setPainel(true);
        }
        $chamado->setPainel(true);
        $chamado->setMensagens($mensagens);
        $this->responderSucesso($chamado, $status);
    }

    // Erro de leitura do getCompleto (diferente de "não encontrado").
    private $erroLeitura = false;

    /**
     * Texto da mensagem já sanitizado, com as quebras de linha em LF.
     */
    private function lerTexto() {
        $texto = $this->getTexto("texto");
        if ($texto !== null) {
            $texto = str_replace(["\r\n", "\r"], "\n", $texto);
        }
        return $texto;
    }

    /**
     * Grava a mensagem do cliente no chamado; true se gravou.
     */
    private function gravarMensagem($idChamado, $idUsuario, $texto) {
        $mensagem = new ModelMensagem();
        $mensagem->setIdChamado((int) $idChamado);
        $mensagem->setIdUsuario((int) $idUsuario);
        $mensagem->setTexto($texto);
        $persistencia = new PersistenciaMensagem();
        return $persistencia->insere($mensagem) !== null;
    }

    /**
     * O chamado do cliente com as mensagens, ou null (não encontrado ou erro: $erroLeitura diz qual).
     */
    private function getCompleto($idUsuario, $id) {
        $this->erroLeitura = false;
        $persistencia = new PersistenciaChamado();
        $chamado = $persistencia->getByUsuarioId($idUsuario, $id);
        if ($chamado === null) {
            $this->erroLeitura = $persistencia->isErro();
            return null;
        }
        $persistenciaMensagem = new PersistenciaMensagem();
        $mensagens = $persistenciaMensagem->getByChamado($id);
        if ($mensagens === null) {
            $this->erroLeitura = true;
            return null;
        }
        $chamado->setMensagens($mensagens);
        return $chamado;
    }

}
