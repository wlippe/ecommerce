<?php

namespace Controller;

use Model\ModelAuditoria;
use Model\ModelFuncionalidade;
use Persistencia\PersistenciaFuncionalidade;
use Persistencia\PersistenciaRecebimento;
use Persistencia\PersistenciaTransportadora;
use Utils\Validate;

/**
 * API do liga/desliga das funcionalidades (F03, só o Dono): a lista com o efeito das dependências e a gravação de uma chave, que
 * nunca deixa a loja sem meio de pagamento ou sem forma de entrega utilizável.
 * @author Walter Felipe Bachmann
 * @since 02/12/2026
 */
class ControllerFuncionalidade extends ControllerPadrao {

    const MENSAGEM_CHAVE = "Funcionalidade desconhecida.";
    const MENSAGEM_PAGAMENTO = "Não é possível desligar: a loja ficaria sem nenhum meio de pagamento utilizável no checkout. Ative outro meio de pagamento antes.";
    const MENSAGEM_ENTREGA = "Não é possível desligar: a loja ficaria sem nenhuma forma de entrega utilizável. Ative outra transportadora ou a retirada antes.";
    const ERRO_PAGAMENTO = 1;
    const ERRO_ENTREGA = 2;

    /**
     * GET: todas as funcionalidades da lista fixa, na ordem da tela, com a linha (ativo) e o efeito real (efetiva).
     */
    public function listar() {
        $persistencia = new PersistenciaFuncionalidade();
        $funcionalidades = $persistencia->getTodas();
        if ($funcionalidades === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($funcionalidades);
    }

    /**
     * POST: chave e ativo (sim/não). Numa transação trava todas as linhas, confere a proteção de venda ao desligar, grava e audita;
     * repetir o valor atual é sucesso sem auditoria. Responde a lista atualizada.
     */
    public function salvar() {
        $chave = $this->getTexto("chave");
        $ativo = $this->getBooleano("ativo");
        $validate = new Validate();
        $validate->required("chave", $chave)->required("ativo", $ativo);
        if ($chave !== null && !ModelFuncionalidade::isChaveValida($chave)) {
            $validate->addError("chave", self::MENSAGEM_CHAVE);
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaFuncionalidade();
        $erro = null;
        $gravou = $this->emTransacao(function () use ($persistencia, $chave, $ativo, &$erro) {
            $funcionalidades = $persistencia->bloquearTodas();
            if ($funcionalidades === null) {
                return false;
            }
            $mapa = [];
            $atual = null;
            foreach ($funcionalidades as $funcionalidade) {
                $mapa[$funcionalidade->getChave()] = $funcionalidade->isAtivo();
                if ($funcionalidade->getChave() === $chave) {
                    $atual = $funcionalidade;
                }
            }
            if ($atual->isAtivo() === $ativo) {
                return true;
            }
            if (!$ativo) {
                $novo = $mapa;
                $novo[$chave] = false;
                $erro = $this->conferirVenda($mapa, $novo);
                if ($erro !== null) {
                    return false;
                }
            }

            $antes = $atual->getRecorteAuditoria();
            $id = $persistencia->gravar($chave, $ativo);
            if ($id === null) {
                return false;
            }
            $atual->setAtivo((int) $ativo);
            return $this->auditar(ModelAuditoria::FUNCIONALIDADE_SALVAR, ModelAuditoria::ENTIDADE_FUNCIONALIDADE, $id, $antes, $atual->getRecorteAuditoria());
        });

        if ($erro === self::ERRO_PAGAMENTO) {
            $validate->addError("ativo", self::MENSAGEM_PAGAMENTO);
            $this->responderErroValidacao($validate);
            return;
        }
        if ($erro === self::ERRO_ENTREGA) {
            $validate->addError("ativo", self::MENSAGEM_ENTREGA);
            $this->responderErroValidacao($validate);
            return;
        }
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $this->listar();
    }

    /**
     * Proteção de venda: com o mapa novo (já com as dependências), a loja não pode perder o último meio de pagamento nem a última
     * forma de entrega utilizáveis que tinha. Devolve ERRO_PAGAMENTO, ERRO_ENTREGA ou null (pode desligar). Erro no banco recusa.
     */
    private function conferirVenda($mapa, $novo) {
        $persistenciaRecebimento = new PersistenciaRecebimento();
        $recebimentos = $persistenciaRecebimento->getDisponiveis();
        if ($recebimentos === null) {
            return self::ERRO_PAGAMENTO;
        }
        if ($this->contarPagamentos($recebimentos, $mapa) > 0 && $this->contarPagamentos($recebimentos, $novo) === 0) {
            return self::ERRO_PAGAMENTO;
        }

        $persistenciaTransportadora = new PersistenciaTransportadora();
        $transportadoras = $persistenciaTransportadora->getAtivas();
        if ($transportadoras === null) {
            return self::ERRO_ENTREGA;
        }
        if ($this->contarEntregas($transportadoras, $mapa) > 0 && $this->contarEntregas($transportadoras, $novo) === 0) {
            return self::ERRO_ENTREGA;
        }
        return null;
    }

    /**
     * Meios de pagamento que o checkout ofereceria com o mapa: disponíveis no cadastro (ativos; PIX manual com a conta ativa), com as
     * credenciais do Mercado Pago quando é dele e com a funcionalidade efetiva.
     */
    private function contarPagamentos($recebimentos, $mapa) {
        $quantidade = 0;
        foreach ($recebimentos as $recebimento) {
            if ($recebimento->isLigadoNoMapa($mapa)) {
                $quantidade++;
            }
        }
        return $quantidade;
    }

    /**
     * Formas de entrega que a cotação ofereceria com o mapa: transportadoras ativas do Melhor Envio com CEP de origem e token, e a
     * retirada ativa, cada uma com a funcionalidade efetiva (a manual ainda não cota).
     */
    private function contarEntregas($transportadoras, $mapa) {
        $quantidade = 0;
        foreach ($transportadoras as $transportadora) {
            if ($transportadora->isLigadaNoMapa($mapa)) {
                $quantidade++;
            }
        }
        return $quantidade;
    }

}
