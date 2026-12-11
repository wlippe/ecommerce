<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Evento da linha do tempo de um pedido: a situação do pedido depois dele, uma descrição curta (sem dados pessoais) e o
 * autor (um usuário ou o Sistema). Gravado na mesma transação da mudança e nunca alterado. autor é o nome lido do usuário
 * (relacionamento: não é coluna do historico).
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ModelHistorico implements JsonSerializable {

    const AUTOR_SISTEMA = "Sistema";
    const DESCRICAO_CRIADO = "Pedido criado";
    const TAMANHO_DESCRICAO = 150;

    private $id;
    private $idPedido;
    private $idUsuario;
    private $situacao;
    private $descricao;
    private $criadoEm;
    private $autor;

    /** Retorna o id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Retorna o id do pedido. */
    public function getIdPedido() {
        return $this->idPedido;
    }

    /** Define o id do pedido. */
    public function setIdPedido($idPedido) {
        $this->idPedido = $idPedido;
        return $this;
    }

    /** Retorna o id do usuário. */
    public function getIdUsuario() {
        return $this->idUsuario;
    }

    /** Define o id do usuário. */
    public function setIdUsuario($idUsuario) {
        $this->idUsuario = $idUsuario;
        return $this;
    }

    /** Retorna a situação. */
    public function getSituacao() {
        return $this->situacao;
    }

    /** Define a situação. */
    public function setSituacao($situacao) {
        $this->situacao = $situacao;
        return $this;
    }

    /** Retorna a descrição curta do registro. */
    public function getDescricao() {
        return $this->descricao;
    }

    /** Define a descrição curta do registro. */
    public function setDescricao($descricao) {
        $this->descricao = $descricao;
        return $this;
    }

    /** Retorna a data e hora de criação (AAAA-MM-DD HH:MM:SS). */
    public function getCriadoEm() {
        return $this->criadoEm;
    }

    /** Define a data e hora de criação (AAAA-MM-DD HH:MM:SS). */
    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /** Retorna o usuário que gerou o registro. */
    public function getAutor() {
        return $this->autor;
    }

    /** Define o usuário que gerou o registro. */
    public function setAutor($autor) {
        $this->autor = $autor;
        return $this;
    }

    /**
     * Sem usuário, o evento foi do sistema (ex.: expiração do prazo de pagamento).
     */
    public function isSistema() {
        return $this->idUsuario === null;
    }

    /**
     * Nome do autor para exibir: "Sistema" sem usuário; usuário sem nome lido também aparece como "Sistema".
     */
    public function getAutorNome() {
        if ($this->isSistema() || $this->autor === null || $this->autor === "") {
            return self::AUTOR_SISTEMA;
        }
        return $this->autor;
    }

    /** Texto da situação do pedido registrada no evento, ou null se desconhecida. */
    public function getSituacaoDescricao() {
        if (isset(ModelPedido::SITUACOES[(int) $this->situacao])) {
            return ModelPedido::SITUACOES[(int) $this->situacao];
        }
        return null;
    }

    /** Formato do evento da linha do tempo na API (autor "Sistema" sem usuário). */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "situacao" => (int) $this->situacao,
            "situacaoDescricao" => $this->getSituacaoDescricao(),
            "descricao" => $this->descricao,
            "autor" => $this->getAutorNome(),
            "criadoEm" => $this->criadoEm
        ];
    }

}
