<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Dados do titular para o "Baixar meus dados" (LGPD; não é tabela): a conta, os endereços e os pedidos com itens, valores,
 * entrega, devolução, as avaliações dos produtos e as versões dos termos e da privacidade aceitas na compra (consentimentos). Nunca a senha, o hash, os
 * tokens, o segredo das duas etapas nem a chave interna do pedido; o CPF sai mascarado, como no resto do site.
 * @author Walter Felipe Bachmann
 * @since 28/11/2026
 */
class ModelExportacao implements JsonSerializable {

    private $geradoEm;
    private $usuario;
    private $enderecos = [];
    private $pedidos = [];
    private $avaliacoes = [];
    private $inscricoes = [];
    private $favoritos = [];
    private $avisos = [];
    private $carrinho = [];
    private $chamados = [];
    private $duvidas = [];

    /** Retorna as dúvidas feitas pelo cliente. */
    public function getDuvidas() {
        return $this->duvidas;
    }

    /** Define as dúvidas feitas pelo cliente. */
    public function setDuvidas($duvidas) {
        $this->duvidas = $duvidas;
        return $this;
    }

    /** Retorna os chamados abertos pelo cliente. */
    public function getChamados() {
        return $this->chamados;
    }

    /** Define os chamados abertos pelo cliente. */
    public function setChamados($chamados) {
        $this->chamados = $chamados;
        return $this;
    }

    /** Retorna a data e hora de geração da exportação. */
    public function getGeradoEm() {
        return $this->geradoEm;
    }

    /** Define a data e hora de geração da exportação. */
    public function setGeradoEm($geradoEm) {
        $this->geradoEm = $geradoEm;
        return $this;
    }

    /** Retorna o usuário dono da exportação. */
    public function getUsuario() {
        return $this->usuario;
    }

    /** Define o usuário dono da exportação. */
    public function setUsuario($usuario) {
        $this->usuario = $usuario;
        return $this;
    }

    /** Retorna os endereços salvos do cliente. */
    public function getEnderecos() {
        return $this->enderecos;
    }

    /** Define os endereços salvos do cliente. */
    public function setEnderecos($enderecos) {
        $this->enderecos = $enderecos;
        return $this;
    }

    /** Retorna a quantidade de pedidos. */
    public function getPedidos() {
        return $this->pedidos;
    }

    /** Define a quantidade de pedidos. */
    public function setPedidos($pedidos) {
        $this->pedidos = $pedidos;
        return $this;
    }

    /** Retorna as avaliações feitas pelo cliente. */
    public function getAvaliacoes() {
        return $this->avaliacoes;
    }

    /** Define as avaliações feitas pelo cliente. */
    public function setAvaliacoes($avaliacoes) {
        $this->avaliacoes = $avaliacoes;
        return $this;
    }

    /** Retorna as inscrições de e-mail do cliente. */
    public function getInscricoes() {
        return $this->inscricoes;
    }

    /** Define as inscrições de e-mail do cliente. */
    public function setInscricoes($inscricoes) {
        $this->inscricoes = $inscricoes;
        return $this;
    }

    /** Retorna os produtos favoritados pelo cliente. */
    public function getFavoritos() {
        return $this->favoritos;
    }

    /** Define os produtos favoritados pelo cliente. */
    public function setFavoritos($favoritos) {
        $this->favoritos = $favoritos;
        return $this;
    }

    /** Retorna os avisos de consentimento do cliente. */
    public function getAvisos() {
        return $this->avisos;
    }

    /** Define os avisos de consentimento do cliente. */
    public function setAvisos($avisos) {
        $this->avisos = $avisos;
        return $this;
    }

    /** Retorna os itens da sacola do cliente. */
    public function getCarrinho() {
        return $this->carrinho;
    }

    /** Define os itens da sacola do cliente. */
    public function setCarrinho($carrinho) {
        $this->carrinho = $carrinho;
        return $this;
    }

    /**
     * Formato do arquivo: os endereços e pedidos usam o próprio formato da API (sem campos internos); consentimentos lista,
     * por pedido, as versões aceitas.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $consentimentos = [];
        foreach ($this->pedidos as $pedido) {
            $consentimentos[] = [
                "pedido" => (int) $pedido->getId(),
                "data" => $pedido->getCriadoEm(),
                "termosVersao" => $pedido->getTermosVersao(),
                "privacidadeVersao" => $pedido->getPrivacidadeVersao()
            ];
        }
        // E54: nota, comentário, situação, data e produto de cada avaliação do titular (sem moderação interna além do motivo da recusa).
        $avaliacoes = [];
        foreach ($this->avaliacoes as $avaliacao) {
            $avaliacoes[] = [
                "produto" => $avaliacao->getProduto(),
                "pedido" => (int) $avaliacao->getIdPedido(),
                "nota" => (int) $avaliacao->getNota(),
                "comentario" => $avaliacao->getComentario(),
                "situacao" => $avaliacao->getSituacaoDescricao(),
                "motivo" => $avaliacao->getMotivo(),
                "resposta" => $avaliacao->getResposta(),
                "data" => $avaliacao->getCriadoEm()
            ];
        }
        // E58: as dúvidas do titular sobre produtos (pergunta, resposta da loja, situação, data e produto).
        $duvidas = [];
        foreach ($this->duvidas as $duvida) {
            $duvidas[] = [
                "produto" => $duvida->getProduto(),
                "pergunta" => $duvida->getPergunta(),
                "resposta" => $duvida->getResposta(),
                "situacao" => $duvida->getSituacaoDescricao(),
                "data" => $duvida->getCriadoEm()
            ];
        }
        // E55: as inscrições na newsletter do titular, do e-mail atual e de e-mails antigos (nunca os tokens).
        $newsletter = [];
        foreach ($this->inscricoes as $inscricao) {
            $newsletter[] = [
                "email" => $inscricao->getEmail(),
                "situacao" => $inscricao->getSituacaoTexto(),
                "origem" => $inscricao->getOrigemTexto(),
                "consentidoEm" => $inscricao->getConsentidoEm(),
                "ip" => $inscricao->getIp(),
                "confirmadoEm" => $inscricao->getConfirmadoEm(),
                "descadastradoEm" => $inscricao->getDescadastradoEm()
            ];
        }
        $favoritos = [];
        foreach ($this->favoritos as $favorito) {
            $favoritos[] = ["produto" => $favorito->getProduto(), "data" => $favorito->getCriadoEm()];
        }
        // Avisos de reposição de qualquer situação (nunca seletor nem validador).
        $avisos = [];
        foreach ($this->avisos as $aviso) {
            $avisos[] = [
                "produto" => $aviso->getProduto(),
                "cor" => $aviso->getCor(),
                "tamanho" => $aviso->getTamanho(),
                "email" => $aviso->getEmail(),
                "situacao" => $aviso->getSituacaoTexto(),
                "criadoEm" => $aviso->getCriadoEm(),
                "enviadoEm" => $aviso->getEnviadoEm()
            ];
        }
        $carrinho = [];
        foreach ($this->carrinho as $item) {
            $variacao = $item->getVariacao();
            $produto = $item->getProduto();
            if ($variacao === null || $produto === null) {
                continue;
            }
            $carrinho[] = [
                "produto" => $produto->getNome(),
                "cor" => $variacao->getCor()->getNome(),
                "tamanho" => $variacao->getTamanho()->getNome(),
                "quantidade" => (int) $item->getQuantidade()
            ];
        }
        return [
            "geradoEm" => $this->geradoEm,
            "conta" => [
                "nome" => $this->usuario->getNome(),
                "email" => $this->usuario->getEmail(),
                "telefone" => $this->usuario->getTelefone(),
                "verificadoEm" => $this->usuario->getVerificadoEm(),
                "criadoEm" => $this->usuario->getCriadoEm(),
                "emailNovo" => $this->usuario->getEmailNovo()
            ],
            "enderecos" => $this->enderecos,
            "pedidos" => $this->pedidos,
            "consentimentos" => $consentimentos,
            "avaliacoes" => $avaliacoes,
            "newsletter" => $newsletter,
            "favoritos" => $favoritos,
            "avisos" => $avisos,
            "carrinho" => $carrinho,
            // E58: os chamados do titular com as mensagens dele e da loja (autor "Loja").
            "chamados" => $this->chamados,
            "duvidas" => $duvidas
        ];
    }

}
