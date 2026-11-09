<?php

namespace Controller;

use Model\ModelAuditoria;
use Model\ModelTransportadora;
use Persistencia\PersistenciaTransportadora;
use Utils\Validate;

/**
 * API do painel para as transportadoras: listar, salvar (sem id cadastra; com id altera o próprio registro) e remover.
 * A retirada na loja é única: só se edita e liga/desliga, nunca se cadastra nem se exclui pela API.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ControllerTransportadora extends ControllerPadrao {

    /**
     * GET: todas as transportadoras, inclusive as desativadas.
     */
    public function listar() {
        $persistencia = new PersistenciaTransportadora();
        $transportadoras = $persistencia->getAllModels();
        if ($transportadoras === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($transportadoras);
    }

    /**
     * POST: id?, nome, tipo (1 Melhor Envio, 2 manual; ignorado na retirada), ativo, prazo_extra, cep e servicos (Melhor
     * Envio; o CEP é obrigatório para ativar) e descricao (retirada; obrigatória para ativar).
     */
    public function salvar() {
        $id = $this->getInteiro("id");
        $persistencia = new PersistenciaTransportadora();
        $validate = new Validate();
        $transportadora = new ModelTransportadora();
        if ($id !== null) {
            $transportadora = $persistencia->getById($id);
            if ($transportadora === null && $persistencia->isErro()) {
                $this->responderErroInterno();
                return;
            }
            if ($transportadora === null) {
                $this->responderNaoEncontrado("Transportadora não encontrada.");
                return;
            }
        }

        $tipo = (int) $transportadora->getTipo();
        if (!$transportadora->isRetirada()) {
            $tipo = $this->getInteiro("tipo");
            if (!ModelTransportadora::isTipoCadastravel($tipo)) {
                $validate->addError("tipo", "Escolha o tipo da transportadora.");
            }
        }

        $nome = $this->getTexto("nome");
        $ativo = $this->getBooleano("ativo") === true;
        $prazoExtra = $this->getInteiro("prazo_extra");
        $validate->required("nome", $nome)->max("nome", $nome, ModelTransportadora::TAMANHO_NOME);
        if ($prazoExtra === null || $prazoExtra < 0 || $prazoExtra > ModelTransportadora::PRAZO_EXTRA_MAXIMO) {
            $validate->addError("prazo_extra", "Informe de 0 a " . ModelTransportadora::PRAZO_EXTRA_MAXIMO . " dias de separação.");
        }

        $cep = null;
        $servicos = null;
        $descricao = null;
        if ($tipo === ModelTransportadora::TIPO_RETIRADA) {
            $descricao = $this->getTexto("descricao");
            $validate->max("descricao", $descricao, ModelTransportadora::TAMANHO_DESCRICAO);
            if ($ativo && $descricao === null) {
                $validate->addError("descricao", "Informe o endereço e o horário da retirada.");
            }
        } else {
            $cep = $this->lerCep($validate);
            $servicos = $this->lerServicos($validate);
            if ($ativo && $tipo === ModelTransportadora::TIPO_MELHOR_ENVIO && $cep === null) {
                $validate->addError("cep", "Informe o CEP de origem para ativar a cotação.");
            }
            if ($ativo && $tipo === ModelTransportadora::TIPO_MANUAL) {
                $validate->addError("ativo", "A transportadora manual ainda não calcula frete; deixe-a desativada.");
            }
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $antes = $transportadora->getRecorteAuditoria();
        $transportadora->setNome($nome);
        $transportadora->setTipo($tipo);
        $transportadora->setAtivo(0);
        if ($ativo) {
            $transportadora->setAtivo(1);
        }
        $transportadora->setPrazoExtra($prazoExtra);
        $transportadora->setCep($cep);
        $transportadora->setServicos($servicos);
        $transportadora->setDescricao($descricao);

        $gravou = $this->emTransacao(function () use ($persistencia, $transportadora, $id, $antes) {
            if ($id === null) {
                return $persistencia->insere($transportadora) !== null
                    && $this->auditar(ModelAuditoria::TRANSPORTADORA_SALVAR, ModelAuditoria::ENTIDADE_TRANSPORTADORA, $transportadora->getId(), null, $transportadora->getRecorteAuditoria());
            }
            return $persistencia->altera($transportadora)
                && $this->auditarAlteracao(ModelAuditoria::TRANSPORTADORA_SALVAR, ModelAuditoria::ENTIDADE_TRANSPORTADORA, $transportadora->getId(), $antes, $transportadora->getRecorteAuditoria());
        });
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        if ($id === null) {
            $this->responderCriado($transportadora);
            return;
        }
        $this->responderSucesso($transportadora);
    }

    /**
     * POST: id. A retirada na loja não se exclui, só se desativa.
     */
    public function remover() {
        $id = $this->getInteiro("id");
        $validate = new Validate();
        if ($id === null) {
            $validate->addError("id", "Informe a transportadora a excluir.");
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaTransportadora();
        $transportadora = $persistencia->getById($id);
        if ($transportadora === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($transportadora === null) {
            $this->responderNaoEncontrado("Transportadora não encontrada.");
            return;
        }
        if ($transportadora->isRetirada()) {
            $validate->addError("id", "A retirada na loja não pode ser excluída; desative-a.");
            $this->responderErroValidacao($validate);
            return;
        }
        $antes = $transportadora->getRecorteAuditoria();
        $gravou = $this->emTransacao(function () use ($persistencia, $transportadora, $antes) {
            return $persistencia->delete($transportadora)
                && $this->auditar(ModelAuditoria::TRANSPORTADORA_REMOVER, ModelAuditoria::ENTIDADE_TRANSPORTADORA, $transportadora->getId(), $antes, null);
        });
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSemConteudo();
    }

    /**
     * CEP de origem só com os 8 dígitos (aceita o hífen da máscara); null se vazio.
     */
    private function lerCep($validate) {
        $cep = $this->getTexto("cep");
        if ($cep === null) {
            return null;
        }
        $cep = str_replace("-", "", $cep);
        if (!ModelTransportadora::isCepValido($cep)) {
            $validate->addError("cep", "Informe um CEP com 8 números.");
            return null;
        }
        return $cep;
    }

    /**
     * Códigos dos serviços aceitos ("1,2"); vazio grava null (aceita todos).
     */
    private function lerServicos($validate) {
        $servicos = ModelTransportadora::normalizarServicos($this->getTexto("servicos"));
        if ($servicos === null || mb_strlen($servicos) > ModelTransportadora::TAMANHO_SERVICOS) {
            $validate->addError("servicos", "Informe os códigos dos serviços separados por vírgula (ex.: 1,2) ou deixe em branco para todos.");
            return null;
        }
        if ($servicos === "") {
            return null;
        }
        return $servicos;
    }

}
