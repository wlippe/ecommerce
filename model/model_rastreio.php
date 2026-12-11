<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Evento de rastreio de uma etiqueta do Melhor Envio (E29): o código da situação no Melhor Envio (posted, delivered...), o
 * texto exibido, a localidade (quando houver) e a data do evento. Vem do webhook ou da consulta e só é inserido (sem repetir o
 * mesmo código na mesma data). Nunca leva dado do destinatário.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ModelRastreio implements JsonSerializable {

    const TAMANHO_SITUACAO = 20;
    const TAMANHO_DESCRICAO = 150;
    // Código do Melhor Envio => texto exibido (painel e cliente); outro código vira "Atualização do envio".
    const DESCRICOES = [
        "created" => "Etiqueta criada no Melhor Envio",
        "pending" => "Etiqueta no carrinho do Melhor Envio",
        "released" => "Etiqueta paga",
        "generated" => "Etiqueta gerada",
        "received" => "Recebido no ponto de coleta",
        "posted" => "Objeto postado",
        "delivered" => "Objeto entregue",
        "canceled" => "Etiqueta cancelada",
        "expired" => "Etiqueta expirada",
        "undelivered" => "Entrega não realizada",
        "paused" => "Entrega pausada: aguarda ação do destinatário",
        "suspended" => "Envio suspenso"
    ];
    const DESCRICAO_PADRAO = "Atualização do envio";

    private $id;
    private $idEntrega;
    private $situacao;
    private $descricao;
    private $localidade;
    private $ocorridoEm;
    private $criadoEm;

    /** Id do evento de rastreio. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do evento de rastreio. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Id da etiqueta (entrega) do evento. */
    public function getIdEntrega() {
        return $this->idEntrega;
    }

    /** Define o id da etiqueta (entrega) do evento. */
    public function setIdEntrega($idEntrega) {
        $this->idEntrega = $idEntrega;
        return $this;
    }

    /** Código da situação no Melhor Envio (posted, delivered...). */
    public function getSituacao() {
        return $this->situacao;
    }

    /** Define o código da situação no Melhor Envio (posted, delivered...). */
    public function setSituacao($situacao) {
        $this->situacao = $situacao;
        return $this;
    }

    /** Texto exibido do evento. */
    public function getDescricao() {
        return $this->descricao;
    }

    /** Define o texto exibido do evento. */
    public function setDescricao($descricao) {
        $this->descricao = $descricao;
        return $this;
    }

    /** Localidade do evento (null quando o Melhor Envio não informa). */
    public function getLocalidade() {
        return $this->localidade;
    }

    /** Define a localidade do evento (null quando o Melhor Envio não informa). */
    public function setLocalidade($localidade) {
        $this->localidade = $localidade;
        return $this;
    }

    /** Data e hora em que o evento ocorreu. */
    public function getOcorridoEm() {
        return $this->ocorridoEm;
    }

    /** Define a data e hora em que o evento ocorreu. */
    public function setOcorridoEm($ocorridoEm) {
        $this->ocorridoEm = $ocorridoEm;
        return $this;
    }

    /** Data e hora em que o evento foi gravado. */
    public function getCriadoEm() {
        return $this->criadoEm;
    }

    /** Define a data e hora em que o evento foi gravado. */
    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /**
     * Chave do evento para não repetir: código + data.
     */
    public function getChave() {
        return $this->situacao . "|" . $this->ocorridoEm;
    }

    /**
     * Código aceito do Melhor Envio: letras minúsculas e sublinhado, até 20 caracteres.
     */
    public static function isSituacaoValida($situacao) {
        return is_string($situacao) && preg_match("/^[a-z_]{1," . self::TAMANHO_SITUACAO . "}$/", $situacao) === 1;
    }

    /** Texto do código de situação (DESCRICOES) ou a descrição padrão para código desconhecido. */
    public static function getDescricaoPadrao($situacao) {
        if (isset(self::DESCRICOES[(string) $situacao])) {
            return self::DESCRICOES[$situacao];
        }
        return self::DESCRICAO_PADRAO;
    }

    /** Formato da API: {id, situacao, descricao, localidade, ocorridoEm}. */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "situacao" => $this->situacao,
            "descricao" => $this->descricao,
            "localidade" => $this->localidade,
            "ocorridoEm" => $this->ocorridoEm
        ];
    }

}
