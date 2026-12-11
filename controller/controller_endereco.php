<?php

namespace Controller;

use Model\ModelEndereco;
use Model\ModelPedido;
use Model\ModelTransportadora;
use Persistencia\PersistenciaEndereco;
use Utils\Sanitizacao;
use Utils\Validate;

/**
 * API dos endereços salvos do cliente logado: listar, salvar (sem id cadastra; com id altera o próprio registro) e remover.
 * Até 5 por cliente e um só padrão (o primeiro vira padrão; apagar o padrão promove o mais antigo). Não é auditado.
 * @author Walter Felipe Bachmann
 * @since 28/11/2026
 */
class ControllerEndereco extends ControllerPadrao {

    const MENSAGEM_LIMITE = "Você já tem 5 endereços salvos. Exclua um para adicionar outro.";

    /**
     * GET: os endereços do cliente logado, o padrão primeiro.
     */
    public function listar() {
        $persistencia = new PersistenciaEndereco();
        $enderecos = $persistencia->getByUsuario($this->getIdUsuarioLogado());
        if ($enderecos === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($enderecos);
    }

    /**
     * POST: id?, apelido?, cep, logradouro, numero, complemento?, bairro, cidade, uf e padrao. Com id altera o próprio
     * endereço (de outro cliente ou inexistente = 404) e nunca cria; marcar como padrão desmarca os outros.
     */
    public function salvar() {
        $id = $this->getInteiro("id");
        $apelido = $this->getTexto("apelido");
        $cep = Sanitizacao::digitos($this->getRequest()->getParametro("cep"));
        $logradouro = $this->getTexto("logradouro");
        $numero = $this->getTexto("numero");
        $complemento = $this->getTexto("complemento");
        $bairro = $this->getTexto("bairro");
        $cidade = $this->getTexto("cidade");
        $uf = $this->getTexto("uf");
        if ($uf !== null) {
            $uf = strtoupper($uf);
        }
        $padrao = $this->getBooleano("padrao") === true;

        $validate = new Validate();
        $validate->max("apelido", $apelido, ModelEndereco::TAMANHO_APELIDO);
        $validate->required("cep", $cep);
        if ($cep !== null && !ModelTransportadora::isCepValido($cep)) {
            $validate->addError("cep", "Informe um CEP válido, com 8 números.");
        }
        $validate->required("logradouro", $logradouro)->max("logradouro", $logradouro, ModelPedido::TAMANHO_LOGRADOURO);
        $validate->required("numero", $numero)->max("numero", $numero, ModelPedido::TAMANHO_NUMERO);
        $validate->max("complemento", $complemento, ModelPedido::TAMANHO_COMPLEMENTO);
        $validate->required("bairro", $bairro)->max("bairro", $bairro, ModelPedido::TAMANHO_BAIRRO);
        $validate->required("cidade", $cidade)->max("cidade", $cidade, ModelPedido::TAMANHO_CIDADE);
        $validate->required("uf", $uf);
        if ($uf !== null && !ModelPedido::isUfValida($uf)) {
            $validate->addError("uf", "Selecione um estado (UF) válido.");
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $idUsuario = $this->getIdUsuarioLogado();
        $persistencia = new PersistenciaEndereco();
        $resultado = null;
        $naoEncontrado = false;
        $limite = false;
        $gravou = $this->emTransacao(function () use ($persistencia, $idUsuario, $id, $apelido, $cep, $logradouro, $numero, $complemento, $bairro, $cidade, $uf, $padrao, &$resultado, &$naoEncontrado, &$limite) {
            if (!$persistencia->bloquearUsuario($idUsuario)) {
                return false;
            }
            if ($id === null) {
                $total = $persistencia->contarPorUsuario($idUsuario);
                if ($total === null) {
                    return false;
                }
                if ($total >= ModelEndereco::LIMITE_POR_CLIENTE) {
                    $limite = true;
                    return false;
                }
                $endereco = new ModelEndereco();
                $endereco->setIdUsuario($idUsuario);
                // O primeiro endereço do cliente já nasce como padrão.
                if ($total === 0) {
                    $padrao = true;
                }
            } else {
                $endereco = $persistencia->getByUsuarioId($idUsuario, $id);
                if ($endereco === null) {
                    $naoEncontrado = !$persistencia->isErro();
                    return false;
                }
                // O padrão só deixa de ser padrão quando outro é marcado.
                if ($endereco->isPadrao()) {
                    $padrao = true;
                }
            }
            $endereco->setApelido($apelido);
            $endereco->setCep($cep);
            $endereco->setLogradouro($logradouro);
            $endereco->setNumero($numero);
            $endereco->setComplemento($complemento);
            $endereco->setBairro($bairro);
            $endereco->setCidade($cidade);
            $endereco->setUf($uf);
            $endereco->setPadrao(0);
            if ($padrao) {
                $endereco->setPadrao(1);
            }
            if ($id === null) {
                if ($persistencia->insere($endereco) === null) {
                    return false;
                }
            } else if (!$persistencia->altera($endereco)) {
                return false;
            }
            if ($padrao && !$persistencia->desmarcarPadrao($idUsuario, $endereco->getId())) {
                return false;
            }
            $resultado = $endereco;
            return true;
        });

        if ($limite) {
            $validate->addError("endereco", self::MENSAGEM_LIMITE);
            $this->responderErroValidacao($validate);
            return;
        }
        if ($naoEncontrado) {
            $this->responderNaoEncontrado("Endereço não encontrado.");
            return;
        }
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        if ($id === null) {
            $this->responderCriado($resultado);
            return;
        }
        $this->responderSucesso($resultado);
    }

    /**
     * POST: id. Só apaga endereço do próprio cliente (outro ou inexistente = 404); apagando o padrão, o mais antigo que sobrar vira padrão.
     */
    public function remover() {
        $id = $this->getInteiro("id");
        if ($id === null) {
            $validate = new Validate();
            $validate->addError("id", "Informe o endereço a excluir.");
            $this->responderErroValidacao($validate);
            return;
        }

        $idUsuario = $this->getIdUsuarioLogado();
        $persistencia = new PersistenciaEndereco();
        $naoEncontrado = false;
        $gravou = $this->emTransacao(function () use ($persistencia, $idUsuario, $id, &$naoEncontrado) {
            if (!$persistencia->bloquearUsuario($idUsuario)) {
                return false;
            }
            $endereco = $persistencia->getByUsuarioId($idUsuario, $id);
            if ($endereco === null) {
                $naoEncontrado = !$persistencia->isErro();
                return false;
            }
            if (!$persistencia->delete($endereco)) {
                return false;
            }
            if ($endereco->isPadrao()) {
                return $persistencia->promoverMaisAntigo($idUsuario);
            }
            return true;
        });

        if ($naoEncontrado) {
            $this->responderNaoEncontrado("Endereço não encontrado.");
            return;
        }
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSemConteudo();
    }

}
