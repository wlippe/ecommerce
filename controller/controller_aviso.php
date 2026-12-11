<?php

namespace Controller;

use Model\ModelAviso;
use Persistencia\PersistenciaAviso;
use Persistencia\PersistenciaLoja;
use Persistencia\PersistenciaProduto;
use Persistencia\PersistenciaVariacao;
use Utils\HttpStatus;
use Utils\Validate;

/**
 * Avisos de reposição, "Avise-me quando chegar" (E51; funcionalidade isolada: para desligar, tire as rotas de /api/avisos e
 * /conta/aviso/cancelar, a chamada do ControllerEstoque e o bloco do template). O cliente com e-mail confirmado pede o aviso de
 * uma variação sem disponível; quando uma entrada ou ajuste de estoque devolve o disponível, reporEstoque() grava o e-mail
 * (notificacao, evento de reposição) na transação do estoque e o ControllerEstoque o envia depois da resposta. Cada aviso sai
 * uma vez. O link de descadastro do e-mail cancela os avisos pendentes do cliente sem login. Não é auditado.
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class ControllerAviso extends ControllerPadrao {

    const ROTA_CANCELAR = "/conta/aviso/cancelar";
    const MENSAGEM_NAO_VERIFICADO = "Confirme seu e-mail para receber avisos de reposição.";
    const MENSAGEM_INDISPONIVEL = "Este produto não está disponível para aviso.";
    const MENSAGEM_DISPONIVEL = "Este tamanho está disponível.";
    const MENSAGEM_LIMITE = "Você já tem 50 avisos de reposição pendentes. Cancele algum para pedir outro.";
    const MENSAGEM_NAO_ENCONTRADO = "Aviso não encontrado.";

    /**
     * GET: os avisos pendentes do cliente logado (produto, cor, tamanho e data), do mais novo ao mais antigo.
     */
    public function listar() {
        $persistencia = new PersistenciaAviso();
        $avisos = $persistencia->getPendentesDoUsuario($this->getIdUsuarioLogado());
        if ($avisos === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($avisos);
    }

    /**
     * POST: id_variacao. Só cliente com e-mail confirmado (403), variação de produto publicado e sem disponível (com disponível =
     * 422). Variação e cliente ficam travados na transação: uma entrada de estoque ao mesmo tempo ou já vê este aviso (e o envia)
     * ou este pedido já vê o disponível (422). Repetir com um aviso pendente devolve o mesmo (200), sem duplicar; até 50 pendentes.
     */
    public function criar() {
        $usuario = self::getUsuarioLogado();
        if (!$usuario->isVerificado()) {
            $this->responderErro(self::MENSAGEM_NAO_VERIFICADO, HttpStatus::FORBIDDEN);
            return;
        }
        $idVariacao = $this->getInteiro("id_variacao");
        $validate = new Validate();
        if ($idVariacao === null || $idVariacao < 1) {
            $validate->addError("id_variacao", "Escolha a cor e o tamanho do produto.");
            $this->responderErroValidacao($validate);
            return;
        }

        $idUsuario = (int) $usuario->getId();
        $email = $usuario->getEmail();
        $persistencia = new PersistenciaAviso();
        $resultado = null;
        $novo = false;
        $gravou = $this->emTransacao(function () use ($persistencia, $idUsuario, $email, $idVariacao, $validate, &$resultado, &$novo) {
            $persistenciaVariacao = new PersistenciaVariacao();
            $variacao = $persistenciaVariacao->getById($idVariacao, true);
            if ($variacao === null) {
                if (!$persistenciaVariacao->isErro()) {
                    $validate->addError("id_variacao", self::MENSAGEM_INDISPONIVEL);
                }
                return false;
            }
            $persistenciaProduto = new PersistenciaProduto();
            $produto = $persistenciaProduto->getPublicadoPorId($variacao->getIdProduto());
            if ($produto === null) {
                if (!$persistenciaProduto->isErro()) {
                    $validate->addError("id_variacao", self::MENSAGEM_INDISPONIVEL);
                }
                return false;
            }
            if (!$persistenciaVariacao->carregarReservado([$variacao])) {
                return false;
            }
            if ($variacao->getDisponivel() > 0) {
                $validate->addError("id_variacao", self::MENSAGEM_DISPONIVEL);
                return false;
            }
            if (!$persistencia->bloquearUsuario($idUsuario)) {
                return false;
            }
            $existente = $persistencia->getPendente($idUsuario, $idVariacao);
            if ($existente === null && $persistencia->isErro()) {
                return false;
            }
            if ($existente !== null) {
                $resultado = $existente;
                return true;
            }
            $total = $persistencia->contarPendentes($idUsuario);
            if ($total === null) {
                return false;
            }
            if ($total >= ModelAviso::LIMITE_PENDENTES) {
                $validate->addError("aviso", self::MENSAGEM_LIMITE);
                return false;
            }
            $aviso = new ModelAviso();
            $aviso->setIdVariacao($idVariacao);
            $aviso->setIdUsuario($idUsuario);
            $aviso->setEmail($email);
            // O token do link só é revelado quando o e-mail é montado (reporEstoque troca o validador); este aqui nunca sai.
            $aviso->gerarTokenPublico();
            if ($persistencia->insere($aviso) === null) {
                return false;
            }
            $resultado = $persistencia->getPendente($idUsuario, $idVariacao);
            $novo = true;
            return $resultado !== null;
        });

        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        if ($novo) {
            $this->responderCriado($resultado);
            return;
        }
        $this->responderSucesso($resultado);
    }

    /**
     * POST: id. Cancela o aviso pendente do próprio cliente (de outro cliente, inexistente ou que já saiu de pendente = 404).
     */
    public function cancelar() {
        $id = $this->getInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
            return;
        }
        $persistencia = new PersistenciaAviso();
        $linhas = $persistencia->cancelarDoUsuario($this->getIdUsuarioLogado(), $id);
        if ($linhas === null) {
            $this->responderErroInterno();
            return;
        }
        if ($linhas === 0) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
            return;
        }
        $this->responderSemConteudo();
    }

    /**
     * POST da tela aberta pelo link do e-mail (campo token), sem login: o botão evita que leitores de link cancelem sozinhos.
     * O token vem de um aviso enviado (o e-mail só sai depois do envio) e cancela todos os avisos pendentes daquele cliente;
     * repetir é inofensivo. Token inválido, de aviso já cancelado ou formato errado = ?erro=link.
     */
    public function cancelarPorLink() {
        $persistencia = new PersistenciaAviso();
        $aviso = $persistencia->getPorToken($this->getTexto("token"));
        if ($aviso === null && $persistencia->isErro()) {
            $this->redirecionar(self::ROTA_CANCELAR . "?erro=interno");
            return;
        }
        if ($aviso === null) {
            $this->redirecionar(self::ROTA_CANCELAR . "?erro=link");
            return;
        }
        if ($persistencia->cancelarPendentesDoUsuario($aviso->getIdUsuario()) === null) {
            $this->redirecionar(self::ROTA_CANCELAR . "?erro=interno");
            return;
        }
        $this->redirecionar(self::ROTA_CANCELAR . "?cancelado=1");
    }

    /**
     * Chamado pelo ControllerEstoque dentro da transação de uma entrada ou ajuste que devolveu o disponível da variação (já
     * travada): trava os avisos pendentes dela (no máximo um lote de 200 por movimentação; o resto fica para a próxima entrada),
     * passa cada um de pendente a enviado por UPDATE condicional (1 linha = é meu) e grava o e-mail de reposição em notificacao.
     * Produto fora da loja não avisa (o link daria 404). Devolve as notificações para enviar depois do commit ([] se nenhuma)
     * ou null se deu erro (quem chamou desfaz a transação).
     */
    public function reporEstoque($variacao, $produto, $cor, $tamanho) {
        if (!$produto->isPublicado()) {
            return [];
        }
        $persistencia = new PersistenciaAviso();
        $avisos = $persistencia->bloquearPendentesDaVariacao($variacao->getId(), ModelAviso::LOTE_REPOSICAO);
        if ($avisos === null) {
            return null;
        }
        if (empty($avisos)) {
            return [];
        }
        $persistenciaLoja = new PersistenciaLoja();
        $loja = $persistenciaLoja->getPublicaOuPadrao();
        $controllerNotificacao = new ControllerNotificacao();
        $notificacoes = [];
        foreach ($avisos as $aviso) {
            $token = $aviso->renovarToken();
            $marcou = $persistencia->marcarEnviado($aviso->getId(), $aviso->getValidador());
            if ($marcou === null) {
                return null;
            }
            if ($marcou !== 1) {
                continue;
            }
            $aviso->setIdProduto($produto->getId());
            $aviso->setProduto($produto->getNome());
            $aviso->setCor($cor->getNome());
            $aviso->setTamanho($tamanho->getNome());
            $notificacao = $controllerNotificacao->registrarReposicao($aviso, $loja, $token);
            if ($notificacao === null) {
                return null;
            }
            $notificacoes[] = $notificacao;
        }
        return $notificacoes;
    }

    /**
     * Envia os e-mails de reposição gravados por reporEstoque, depois do commit e da resposta. Falha de envio só vai para o Log
     * e fica na lista de E-mails do painel para reenvio; nunca lança exceção.
     */
    public function enviarReposicoes($notificacoes) {
        $controllerNotificacao = new ControllerNotificacao();
        foreach ($notificacoes as $notificacao) {
            $controllerNotificacao->enviar($notificacao);
        }
    }

}
