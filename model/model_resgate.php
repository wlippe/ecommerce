<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Dinheiro;

/**
 * Uso de um cupom (E52): um por pedido, gravado na transação do pedido. desconto é o benefício na compra (desconto nos
 * produtos ou o frete dispensado). Ativo conta no limite do cupom; liberado é o uso devolvido pelo cancelamento ou pela
 * expiração antes do pagamento. nome, email e pedidoSituacao vêm do JOIN da lista do painel (não são colunas).
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ModelResgate implements JsonSerializable {

    const SITUACAO_ATIVO = 1;
    const SITUACAO_LIBERADO = 2;
    const SITUACOES = [
        self::SITUACAO_ATIVO => "Ativo",
        self::SITUACAO_LIBERADO => "Liberado"
    ];

    private $id;
    private $idCupom;
    private $idPedido;
    private $idUsuario;
    private $desconto = "0.00";
    private $situacao = self::SITUACAO_ATIVO;
    private $criadoEm;
    private $nome;
    private $email;
    private $pedidoSituacao;

    /** Id do uso do cupom. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do uso do cupom. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Id do cupom usado. */
    public function getIdCupom() {
        return $this->idCupom;
    }

    /** Define o id do cupom usado. */
    public function setIdCupom($idCupom) {
        $this->idCupom = $idCupom;
        return $this;
    }

    /** Id do pedido do uso. */
    public function getIdPedido() {
        return $this->idPedido;
    }

    /** Define o id do pedido do uso. */
    public function setIdPedido($idPedido) {
        $this->idPedido = $idPedido;
        return $this;
    }

    /** Id do cliente que usou o cupom. */
    public function getIdUsuario() {
        return $this->idUsuario;
    }

    /** Define o id do cliente que usou o cupom. */
    public function setIdUsuario($idUsuario) {
        $this->idUsuario = $idUsuario;
        return $this;
    }

    /** Benefício do cupom na compra (desconto nos produtos ou frete dispensado), em reais. */
    public function getDesconto() {
        return $this->desconto;
    }

    /** Define o benefício do cupom na compra (desconto nos produtos ou frete dispensado), em reais. */
    public function setDesconto($desconto) {
        $this->desconto = $desconto;
        return $this;
    }

    /** Situação do uso (SITUACAO_*: ativo ou liberado). */
    public function getSituacao() {
        return $this->situacao;
    }

    /** Define a situação do uso (SITUACAO_*: ativo ou liberado). */
    public function setSituacao($situacao) {
        $this->situacao = $situacao;
        return $this;
    }

    /** Data e hora de criação do registro. */
    public function getCriadoEm() {
        return $this->criadoEm;
    }

    /** Define a data e hora de criação do registro. */
    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /** Nome do cliente (vem do JOIN da lista do painel; não é coluna). */
    public function getNome() {
        return $this->nome;
    }

    /** Define o nome do cliente (vem do JOIN da lista do painel; não é coluna). */
    public function setNome($nome) {
        $this->nome = $nome;
        return $this;
    }

    /** E-mail do cliente (vem do JOIN da lista do painel; não é coluna). */
    public function getEmail() {
        return $this->email;
    }

    /** Define o e-mail do cliente (vem do JOIN da lista do painel; não é coluna). */
    public function setEmail($email) {
        $this->email = $email;
        return $this;
    }

    /** Situação atual do pedido (vem do JOIN da lista do painel; não é coluna). */
    public function getPedidoSituacao() {
        return $this->pedidoSituacao;
    }

    /** Define a situação atual do pedido (vem do JOIN da lista do painel; não é coluna). */
    public function setPedidoSituacao($pedidoSituacao) {
        $this->pedidoSituacao = $pedidoSituacao;
        return $this;
    }

    /** Texto da situação do uso (null se desconhecida). */
    public function getSituacaoDescricao() {
        if (isset(self::SITUACOES[(int) $this->situacao])) {
            return self::SITUACOES[(int) $this->situacao];
        }
        return null;
    }

    /**
     * Formato do painel: pedido, cliente (nome e e-mail da conta), desconto em reais, data e situação do uso e do pedido.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $pedidoSituacao = null;
        $pedidoSituacaoDescricao = null;
        if ($this->pedidoSituacao !== null) {
            $pedidoSituacao = (int) $this->pedidoSituacao;
            $pedidoSituacaoDescricao = ModelPedido::SITUACOES[$pedidoSituacao];
        }
        return [
            "id" => (int) $this->id,
            "idPedido" => (int) $this->idPedido,
            "nome" => $this->nome,
            "email" => $this->email,
            "desconto" => Dinheiro::paraDecimal(Dinheiro::paraCentavos($this->desconto)),
            "situacao" => (int) $this->situacao,
            "situacaoDescricao" => $this->getSituacaoDescricao(),
            "pedidoSituacao" => $pedidoSituacao,
            "pedidoSituacaoDescricao" => $pedidoSituacaoDescricao,
            "criadoEm" => $this->criadoEm
        ];
    }

}
