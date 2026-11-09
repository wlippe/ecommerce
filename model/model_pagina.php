<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Página institucional da loja (termos, privacidade, trocas, entrega e contato), de texto puro e editável no painel.
 * A versão sobe a cada gravação; o pedido guarda a versão dos termos e da privacidade aceitos na compra.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ModelPagina implements JsonSerializable {

    const SLUG_TERMOS = "termos";
    const SLUG_PRIVACIDADE = "privacidade";
    const SLUG_TROCAS = "trocas";
    const SLUG_ENTREGA = "entrega";
    const SLUG_CONTATO = "contato";

    // Lista fixa: não se cadastra nem se exclui página; só se edita o texto.
    const SLUGS = [self::SLUG_TERMOS, self::SLUG_PRIVACIDADE, self::SLUG_TROCAS, self::SLUG_ENTREGA, self::SLUG_CONTATO];

    const TAMANHO_TITULO = 100;
    const TAMANHO_CONTEUDO = 20000;

    private $id;
    private $slug;
    private $titulo;
    private $conteudo;
    private $versao = 1;
    private $ativo = 1;
    private $atualizadoEm;

    public function getId() {
        return $this->id;
    }

    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    public function getSlug() {
        return $this->slug;
    }

    public function setSlug($slug) {
        $this->slug = $slug;
        return $this;
    }

    public function getTitulo() {
        return $this->titulo;
    }

    public function setTitulo($titulo) {
        $this->titulo = $titulo;
        return $this;
    }

    public function getConteudo() {
        return $this->conteudo;
    }

    public function setConteudo($conteudo) {
        $this->conteudo = $conteudo;
        return $this;
    }

    public function getVersao() {
        return $this->versao;
    }

    public function setVersao($versao) {
        $this->versao = $versao;
        return $this;
    }

    public function getAtivo() {
        return $this->ativo;
    }

    public function setAtivo($ativo) {
        $this->ativo = $ativo;
        return $this;
    }

    /**
     * Página ligada no painel (não considera o liga/desliga geral da loja).
     */
    public function isAtivo() {
        return (int) $this->ativo === 1;
    }

    public function getAtualizadoEm() {
        return $this->atualizadoEm;
    }

    public function setAtualizadoEm($atualizadoEm) {
        $this->atualizadoEm = $atualizadoEm;
        return $this;
    }

    /**
     * O slug é um dos da lista fixa (comparação estrita; nada fora dela vira consulta).
     */
    public static function isSlugValido($slug) {
        return is_string($slug) && in_array($slug, self::SLUGS, true);
    }

    /**
     * Formato da API: o conteúdo sai como texto puro; quem exibe escapa (a tela usa interpolação do Angular, nunca HTML).
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "slug" => $this->slug,
            "titulo" => $this->titulo,
            "conteudo" => $this->conteudo,
            "versao" => (int) $this->versao,
            "ativo" => $this->isAtivo(),
            "atualizadoEm" => $this->atualizadoEm
        ];
    }

}
