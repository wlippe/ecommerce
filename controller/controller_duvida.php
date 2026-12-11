<?php

namespace Controller;

use Model\ModelAuditoria;
use Model\ModelDuvida;
use Persistencia\PersistenciaDuvida;
use Persistencia\PersistenciaLoja;
use Persistencia\PersistenciaProduto;
use Utils\Ambiente;
use Utils\HttpStatus;
use Utils\Pagina;
use Utils\Validate;

/**
 * Dúvidas sobre os produtos (E58; funcionalidade isolada: ver o bloco "E58" do web.php). Público: lista das publicadas de um
 * produto. Cliente: pergunta (fica pendente até a loja responder) e vê as próprias dúvidas do produto. A moderação é do painel.
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class ControllerDuvida extends ControllerPadrao {

    const MENSAGEM_PRODUTO_NAO_ENCONTRADO = "Produto não encontrado.";
    const MENSAGEM_NAO_ENCONTRADA = "Dúvida não encontrada.";
    const MENSAGEM_CONFLITO = "A dúvida mudou; atualize a tela.";
    const MENSAGEM_RECUSADA = "A dúvida foi recusada e não pode ser respondida.";
    const MENSAGEM_JA_RECUSADA = "A dúvida já está recusada.";
    const FILTRO_TODAS = "todas";
    const MENSAGEM_LIMITE_PENDENTES = "Você já tem 5 perguntas aguardando resposta. Espere a loja responder para perguntar de novo.";

    /**
     * GET público ?id_produto=N&pagina=N: as dúvidas publicadas do produto publicado, da mais recente, 5 por página, com o autor
     * abreviado, pergunta, resposta e data (nunca e-mail nem id do usuário). Produto inexistente, rascunho ou arquivado = 404.
     */
    public function listar() {
        $produto = $this->buscarProdutoPublicado();
        if ($produto === false) {
            return;
        }
        $pagina = new Pagina();
        $pagina->setPagina($this->getQueryInteiro("pagina"));
        $pagina->setPorPagina(ModelDuvida::POR_PAGINA_PUBLICA);
        $persistencia = new PersistenciaDuvida();
        $duvidas = $persistencia->getPublicas($produto->getId(), $pagina);
        if ($duvidas === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderPagina($duvidas, $pagina);
    }

    /**
     * Cliente, GET ?id_produto=N: as dúvidas do próprio cliente naquele produto, em qualquer situação (a página mostra "aguardando
     * resposta"). Produto inexistente ou não publicado = 404.
     */
    public function minhas() {
        $produto = $this->buscarProdutoPublicado();
        if ($produto === false) {
            return;
        }
        $persistencia = new PersistenciaDuvida();
        $duvidas = $persistencia->getByUsuarioProduto($this->getIdUsuarioLogado(), $produto->getId());
        if ($duvidas === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($duvidas);
    }

    /**
     * Cliente, POST (id_produto, pergunta de 5 a 500 caracteres, texto puro): grava a dúvida como pendente e responde 201 com ela.
     * Produto não publicado = 404; com 5 dúvidas já aguardando resposta, 422 em "pergunta" (limite conferido com a linha do cliente
     * travada, para requisições juntas não furarem).
     */
    public function perguntar() {
        $pergunta = $this->getTexto("pergunta");
        if ($pergunta !== null) {
            $pergunta = str_replace(["\r\n", "\r"], "\n", $pergunta);
        }
        $produto = $this->buscarProdutoPublicado($this->getInteiro("id_produto"));
        if ($produto === false) {
            return;
        }
        $validate = new Validate();
        $validate->required("pergunta", $pergunta)->min("pergunta", $pergunta, ModelDuvida::TAMANHO_MINIMO_PERGUNTA)
            ->max("pergunta", $pergunta, ModelDuvida::TAMANHO_PERGUNTA);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $idUsuario = (int) $this->getIdUsuarioLogado();
        $persistencia = new PersistenciaDuvida();
        $limite = false;
        $gravada = null;
        $gravou = $this->emTransacao(function () use ($persistencia, $idUsuario, $produto, $pergunta, &$limite, &$gravada) {
            if (!$persistencia->bloquearUsuario($idUsuario)) {
                return false;
            }
            $pendentes = $persistencia->contarPendentes($idUsuario);
            if ($pendentes === null) {
                return false;
            }
            if ($pendentes >= ModelDuvida::LIMITE_PENDENTES) {
                $limite = true;
                return false;
            }
            $duvida = new ModelDuvida();
            $duvida->setIdProduto($produto->getId());
            $duvida->setIdUsuario($idUsuario);
            $duvida->setPergunta($pergunta);
            $duvida->setSituacao(ModelDuvida::SITUACAO_PENDENTE);
            $inserida = $persistencia->insere($duvida);
            if ($inserida === null) {
                return false;
            }
            $gravada = $persistencia->getDetalhe($inserida->getId());
            return $gravada !== null;
        });

        if ($limite) {
            $validate->addError("pergunta", self::MENSAGEM_LIMITE_PENDENTES);
            $this->responderErroValidacao($validate);
            return;
        }
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $this->responderCriado($gravada);
    }

    /**
     * Painel, GET: lista paginada no servidor (pagina, por_pagina, busca por produto, pergunta ou nome do cliente, ordem, direcao).
     * situacao: 1 pendente, 2 publicada, 3 recusada ou "todas"; sem o parâmetro, só as pendentes. Outro valor = 422.
     */
    public function listarPainel() {
        $pagina = $this->lerPagina(PersistenciaDuvida::ORDENS);
        if ($pagina === null) {
            return;
        }
        $situacao = ModelDuvida::SITUACAO_PENDENTE;
        $texto = $this->getQueryTexto("situacao");
        if ($texto === self::FILTRO_TODAS) {
            $situacao = null;
        } else if ($texto !== null) {
            $situacao = $this->getQueryInteiro("situacao");
            if ($situacao === null || !isset(ModelDuvida::SITUACOES[$situacao])) {
                $this->responderErro("Situação inválida.", HttpStatus::UNPROCESSABLE_ENTITY);
                return;
            }
        }
        $persistencia = new PersistenciaDuvida();
        $duvidas = $persistencia->getPagina($pagina, $situacao);
        if ($duvidas === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderPagina($duvidas, $pagina);
    }

    /**
     * Painel, GET ?id=N: a dúvida com produto, cliente (nome e e-mail, nunca CPF) e respondente; 404 se não existe.
     */
    public function detalharPainel() {
        $id = $this->getQueryInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        $this->responderDetalhePainel($id, HttpStatus::OK);
    }

    /**
     * Painel, POST (id, resposta de 1 a 1000, texto puro): pendente ou publicada vira publicada com a resposta (editar uma já
     * publicada vale). Recusada = 422. UPDATE condicional pela situação lida (409 se mudou); na primeira publicação registra o e-mail
     * ao cliente (conta excluída não recebe) na mesma transação e o envia depois da resposta. Audita duvida.responder.
     */
    public function responderPainel() {
        $id = $this->getInteiro("id");
        $resposta = $this->getTexto("resposta");
        if ($resposta !== null) {
            $resposta = str_replace(["\r\n", "\r"], "\n", $resposta);
        }
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        $validate = new Validate();
        $validate->required("resposta", $resposta)->max("resposta", $resposta, ModelDuvida::TAMANHO_RESPOSTA);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $idAdmin = (int) $this->getIdUsuarioLogado();
        $persistenciaLoja = new PersistenciaLoja();
        $nomeLoja = $persistenciaLoja->getPublicaOuPadrao()->getNome();
        $persistencia = new PersistenciaDuvida();
        $naoEncontrado = false;
        $mudou = false;
        $notificacao = null;
        $gravou = $this->emTransacao(function () use ($persistencia, $idAdmin, $id, $resposta, $nomeLoja, $validate, &$naoEncontrado, &$mudou, &$notificacao) {
            $lida = $persistencia->bloquearPorId($id);
            if ($lida === null) {
                $naoEncontrado = !$persistencia->isErro();
                return false;
            }
            if ($lida->isRecusada()) {
                $validate->addError("id", self::MENSAGEM_RECUSADA);
                return false;
            }
            $completa = $persistencia->getDetalhe($id);
            if ($completa === null) {
                return false;
            }
            if ($lida->isPublicada() && $lida->getResposta() === $resposta) {
                return true;
            }
            $primeira = $lida->isPendente();
            $antes = $lida->getRecorteSituacaoAuditoria();
            $linhas = $persistencia->responder($lida, $resposta, $idAdmin);
            if ($linhas !== 1) {
                $mudou = $linhas === 0;
                return false;
            }
            $nova = clone $lida;
            $nova->setSituacao(ModelDuvida::SITUACAO_PUBLICADA);
            if (!$this->auditarAlteracao(ModelAuditoria::DUVIDA_RESPONDER, ModelAuditoria::ENTIDADE_DUVIDA, $lida->getId(), $antes, $nova->getRecorteRespostaAuditoria())) {
                return false;
            }
            // Só a primeira publicação avisa o cliente; conta excluída (e-mail anonimizado) não recebe.
            if ($primeira && $completa->getExcluido() === null) {
                $controllerNotificacao = new ControllerNotificacao();
                $notificacao = $controllerNotificacao->registrarRespostaDuvida($completa, $completa->getEmail(), $nomeLoja);
                if ($notificacao === null) {
                    return false;
                }
            }
            return true;
        });

        if (!$this->responderFalhaPainel($gravou, $naoEncontrado, $mudou, $validate)) {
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
     * Painel, POST (id): pendente ou publicada vira recusada e some da loja (sem e-mail). Já recusada = 422; UPDATE condicional pela
     * situação lida (409 se mudou). Audita duvida.recusar.
     */
    public function recusarPainel() {
        $id = $this->getInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        $validate = new Validate();
        $persistencia = new PersistenciaDuvida();
        $naoEncontrado = false;
        $mudou = false;
        $gravou = $this->emTransacao(function () use ($persistencia, $id, $validate, &$naoEncontrado, &$mudou) {
            $lida = $persistencia->bloquearPorId($id);
            if ($lida === null) {
                $naoEncontrado = !$persistencia->isErro();
                return false;
            }
            if ($lida->isRecusada()) {
                $validate->addError("id", self::MENSAGEM_JA_RECUSADA);
                return false;
            }
            $antes = $lida->getRecorteSituacaoAuditoria();
            $linhas = $persistencia->recusar($lida);
            if ($linhas !== 1) {
                $mudou = $linhas === 0;
                return false;
            }
            $nova = clone $lida;
            $nova->setSituacao(ModelDuvida::SITUACAO_RECUSADA);
            return $this->auditarAlteracao(ModelAuditoria::DUVIDA_RECUSAR, ModelAuditoria::ENTIDADE_DUVIDA, $lida->getId(), $antes, $nova->getRecorteSituacaoAuditoria());
        });

        if (!$this->responderFalhaPainel($gravou, $naoEncontrado, $mudou, $validate)) {
            return;
        }
        $this->responderDetalhePainel($id, HttpStatus::OK);
    }

    /**
     * Responde o erro de uma gravação do painel que não deu certo (404, 422, 409 ou 500) e devolve false; com sucesso devolve true.
     */
    private function responderFalhaPainel($gravou, $naoEncontrado, $mudou, $validate) {
        if ($gravou) {
            return true;
        }
        if ($naoEncontrado) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
        } else if (!$validate->check()) {
            $this->responderErroValidacao($validate);
        } else if ($mudou) {
            $this->responderErro(self::MENSAGEM_CONFLITO, HttpStatus::CONFLICT);
        } else {
            $this->responderErroInterno();
        }
        return false;
    }

    /**
     * Responde o detalhe do painel da dúvida, ou 404/500 se sumiu ou o banco falhou.
     */
    private function responderDetalhePainel($id, $status) {
        $persistencia = new PersistenciaDuvida();
        $duvida = $persistencia->getDetalhe($id);
        if ($duvida === null) {
            if ($persistencia->isErro()) {
                $this->responderErroInterno();
            } else {
                $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            }
            return;
        }
        $duvida->setVisao(ModelDuvida::VISAO_PAINEL);
        $this->responderSucesso($duvida, $status);
    }

    /**
     * Lê o produto da requisição (query id_produto, ou o id informado) e confere que está publicado. Responde 404 ou 500 e devolve
     * false quando não serve; senão devolve o produto.
     */
    private function buscarProdutoPublicado($idInformado = null) {
        $idProduto = $idInformado;
        if ($idProduto === null) {
            $idProduto = $this->getQueryInteiro("id_produto");
        }
        if ($idProduto === null || $idProduto < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_PRODUTO_NAO_ENCONTRADO);
            return false;
        }
        $persistenciaProduto = new PersistenciaProduto();
        $produto = $persistenciaProduto->getPublicadoPorId($idProduto);
        if ($produto === null) {
            if ($persistenciaProduto->isErro()) {
                $this->responderErroInterno();
            } else {
                $this->responderNaoEncontrado(self::MENSAGEM_PRODUTO_NAO_ENCONTRADO);
            }
            return false;
        }
        return $produto;
    }

}
