<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Devolução por arrependimento (CDC art. 49) de um pedido: uma por pedido, com o protocolo que o cliente guarda como recibo.
 * Solicitada pelo cliente, recebida (o item chegou à loja) e concluída (itens avaliados) ou recusada (com justificativa) pelo
 * painel. A situação só muda por transição condicional da persistência. A observação é a justificativa da recusa (o cliente
 * vê) ou o resumo da avaliação (só o painel vê).
 * @author Walter Felipe Bachmann
 * @since 09/11/2026
 */
class ModelDevolucao implements JsonSerializable {

    const SITUACAO_SOLICITADA = 1;
    const SITUACAO_RECEBIDA = 2;
    const SITUACAO_CONCLUIDA = 3;
    const SITUACAO_RECUSADA = 4;
    const SITUACOES = [
        self::SITUACAO_SOLICITADA => "Solicitada",
        self::SITUACAO_RECEBIDA => "Recebida na loja",
        self::SITUACAO_CONCLUIDA => "Concluída",
        self::SITUACAO_RECUSADA => "Recusada"
    ];
    const TAMANHO_MOTIVO = 500;
    const TAMANHO_OBSERVACAO = 500;
    // Nota livre do administrador na avaliação (soma ao resumo, dentro dos 500 da observação).
    const TAMANHO_NOTA_AVALIACAO = 300;
    const TAMANHO_PROTOCOLO = 10;
    // Dias corridos do arrependimento, contados da entrega (CDC art. 49).
    const PRAZO_DIAS = 7;
    const ALFABETO_PROTOCOLO = "ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789";

    private $id;
    private $idPedido;
    private $idUsuario;
    private $protocolo;
    private $motivo;
    private $situacao = self::SITUACAO_SOLICITADA;
    private $observacao;
    private $criadoEm;
    private $atualizadoEm;
    // Painel: mostra também a observação da avaliação (o cliente só vê a justificativa da recusa).
    private $interno = false;

    public function getId() {
        return $this->id;
    }

    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    public function getIdPedido() {
        return $this->idPedido;
    }

    public function setIdPedido($idPedido) {
        $this->idPedido = $idPedido;
        return $this;
    }

    public function getIdUsuario() {
        return $this->idUsuario;
    }

    public function setIdUsuario($idUsuario) {
        $this->idUsuario = $idUsuario;
        return $this;
    }

    public function getProtocolo() {
        return $this->protocolo;
    }

    public function setProtocolo($protocolo) {
        $this->protocolo = $protocolo;
        return $this;
    }

    public function getMotivo() {
        return $this->motivo;
    }

    public function setMotivo($motivo) {
        $this->motivo = $motivo;
        return $this;
    }

    public function getSituacao() {
        return $this->situacao;
    }

    public function setSituacao($situacao) {
        $this->situacao = $situacao;
        return $this;
    }

    public function getObservacao() {
        return $this->observacao;
    }

    public function setObservacao($observacao) {
        $this->observacao = $observacao;
        return $this;
    }

    public function getCriadoEm() {
        return $this->criadoEm;
    }

    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    public function getAtualizadoEm() {
        return $this->atualizadoEm;
    }

    public function setAtualizadoEm($atualizadoEm) {
        $this->atualizadoEm = $atualizadoEm;
        return $this;
    }

    public function isInterno() {
        return $this->interno;
    }

    public function setInterno($interno) {
        $this->interno = $interno;
        return $this;
    }

    public function isSolicitada() {
        return (int) $this->situacao === self::SITUACAO_SOLICITADA;
    }

    public function isRecebida() {
        return (int) $this->situacao === self::SITUACAO_RECEBIDA;
    }

    public function isRecusada() {
        return (int) $this->situacao === self::SITUACAO_RECUSADA;
    }

    /**
     * Em andamento (solicitada ou recebida): ainda pede ação da loja.
     */
    public function isAberta() {
        return $this->isSolicitada() || $this->isRecebida();
    }

    public function getSituacaoDescricao() {
        if (isset(self::SITUACOES[(int) $this->situacao])) {
            return self::SITUACOES[(int) $this->situacao];
        }
        return null;
    }

    /**
     * Protocolo novo de 10 caracteres (A-Z e 0-9) sorteado com random_int; o banco garante que não se repete (UNIQUE).
     */
    public static function gerarProtocolo() {
        $protocolo = "";
        $ultimo = strlen(self::ALFABETO_PROTOCOLO) - 1;
        for ($posicao = 0; $posicao < self::TAMANHO_PROTOCOLO; $posicao++) {
            $protocolo .= self::ALFABETO_PROTOCOLO[random_int(0, $ultimo)];
        }
        return $protocolo;
    }

    /**
     * Resumo da avaliação dos itens para a linha do tempo: "2 voltaram ao estoque, 1 avariado".
     */
    public static function descreverAvaliacao($voltaram, $avariados) {
        $texto = (int) $voltaram . " voltaram ao estoque";
        if ((int) $voltaram === 1) {
            $texto = "1 voltou ao estoque";
        }
        if ((int) $avariados === 1) {
            return $texto . ", 1 avariado";
        }
        return $texto . ", " . (int) $avariados . " avariados";
    }

    /**
     * Recorte para a auditoria (mapa campo => valor): situação e a observação da loja (resumo da avaliação ou justificativa).
     * Nunca o motivo do cliente.
     */
    public function getRecorteAuditoria() {
        return [
            "situacao" => $this->getSituacaoDescricao(),
            "observacao" => $this->observacao
        ];
    }

    /**
     * Formato da API: o recibo (protocolo, situação, motivo e datas). A observação sai só na recusa (a justificativa) ou no painel.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $json = [
            "id" => (int) $this->id,
            "protocolo" => $this->protocolo,
            "situacao" => (int) $this->situacao,
            "situacaoDescricao" => $this->getSituacaoDescricao(),
            "motivo" => $this->motivo,
            "criadoEm" => $this->criadoEm,
            "atualizadoEm" => $this->atualizadoEm
        ];
        if ($this->interno || $this->isRecusada()) {
            $json["observacao"] = $this->observacao;
        }
        return $json;
    }

}
