<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Criptografia;

/**
 * Pedido de aviso de reposição do cliente ("Avise-me quando chegar", E51): uma variação sem disponível. Pendente até uma
 * entrada ou ajuste de estoque devolver o disponível; aí vira enviado (e-mail gravado em notificacao) ou, se o cliente
 * desistir, cancelado. O token do link de descadastro é seletor + validador, como o da tabela token: o banco guarda só o hash
 * do validador, que é renovado quando o e-mail é montado (o link só existe no e-mail).
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class ModelAviso implements JsonSerializable {

    const SITUACAO_PENDENTE = 1;
    const SITUACAO_ENVIADO = 2;
    const SITUACAO_CANCELADO = 3;
    const LIMITE_PENDENTES = 50;
    const LOTE_REPOSICAO = 200;
    const ROTA_CANCELAR = "/conta/aviso/cancelar?token=";

    private $id;
    private $idVariacao;
    private $idUsuario;
    private $email;
    private $seletor;
    private $validador;
    private $situacao = self::SITUACAO_PENDENTE;
    private $criadoEm;
    private $enviadoEm;
    private $idProduto;
    private $produto;
    private $cor;
    private $tamanho;

    /** Id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Id da variação (cor e tamanho). */
    public function getIdVariacao() {
        return $this->idVariacao;
    }

    /** Define o id da variação. */
    public function setIdVariacao($idVariacao) {
        $this->idVariacao = $idVariacao;
        return $this;
    }

    /** Id do usuário. */
    public function getIdUsuario() {
        return $this->idUsuario;
    }

    /** Define o id do usuário. */
    public function setIdUsuario($idUsuario) {
        $this->idUsuario = $idUsuario;
        return $this;
    }

    /** E-mail. */
    public function getEmail() {
        return $this->email;
    }

    /** Define o e-mail. */
    public function setEmail($email) {
        $this->email = $email;
        return $this;
    }

    /** Seletor público. */
    public function getSeletor() {
        return $this->seletor;
    }

    /** Define o seletor. */
    public function setSeletor($seletor) {
        $this->seletor = $seletor;
        return $this;
    }

    /** Validador (hash). */
    public function getValidador() {
        return $this->validador;
    }

    /** Define o validador. */
    public function setValidador($validador) {
        $this->validador = $validador;
        return $this;
    }

    /** Situação (SITUACAO_*). */
    public function getSituacao() {
        return $this->situacao;
    }

    /** Define a situação (SITUACAO_*). */
    public function setSituacao($situacao) {
        $this->situacao = $situacao;
        return $this;
    }

    /** Data e hora de criação. */
    public function getCriadoEm() {
        return $this->criadoEm;
    }

    /** Define a data de criação. */
    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /** Data e hora de envio. */
    public function getEnviadoEm() {
        return $this->enviadoEm;
    }

    /** Define a data de envio. */
    public function setEnviadoEm($enviadoEm) {
        $this->enviadoEm = $enviadoEm;
        return $this;
    }

    /** Id do produto. */
    public function getIdProduto() {
        return $this->idProduto;
    }

    /** Define o id do produto. */
    public function setIdProduto($idProduto) {
        $this->idProduto = $idProduto;
        return $this;
    }

    /** Produto. */
    public function getProduto() {
        return $this->produto;
    }

    /** Define o produto. */
    public function setProduto($produto) {
        $this->produto = $produto;
        return $this;
    }

    /** Cor. */
    public function getCor() {
        return $this->cor;
    }

    /** Define a cor. */
    public function setCor($cor) {
        $this->cor = $cor;
        return $this;
    }

    /** Tamanho. */
    public function getTamanho() {
        return $this->tamanho;
    }

    /** Define o tamanho. */
    public function setTamanho($tamanho) {
        $this->tamanho = $tamanho;
        return $this;
    }

    /** Texto curto da situação do aviso. */
    public function getSituacaoTexto() {
        if ((int) $this->situacao === self::SITUACAO_ENVIADO) {
            return "enviado";
        }
        if ((int) $this->situacao === self::SITUACAO_CANCELADO) {
            return "cancelado";
        }
        return "pendente";
    }

    /** Aviso ainda não enviado nem cancelado. */
    public function isPendente() {
        return (int) $this->situacao === self::SITUACAO_PENDENTE;
    }

    /**
     * Gera seletor e validador aleatórios, guarda só o hash do validador e devolve o token (seletor + validador).
     */
    public function gerarTokenPublico() {
        $seletor = Criptografia::gerarToken(ModelToken::BYTES_SELETOR);
        $this->seletor = $seletor;
        return $seletor . $this->renovarValidador();
    }

    /**
     * Troca o validador por outro aleatório (o hash vai para $this->validador) e devolve o token completo para o link do e-mail.
     */
    public function renovarToken() {
        return $this->seletor . $this->renovarValidador();
    }

    /** Sorteia um validador novo, guarda só o hash e devolve o texto puro. */
    private function renovarValidador() {
        $validador = Criptografia::gerarToken(ModelToken::BYTES_VALIDADOR);
        $this->validador = Criptografia::hashToken($validador);
        return $validador;
    }

    /**
     * Confere, em tempo constante, se o token recebido tem o validador deste aviso.
     */
    public function isTokenPublicoValido($tokenPublico) {
        $validador = substr((string) $tokenPublico, ModelToken::BYTES_SELETOR * 2);
        return Criptografia::compararToken($this->validador, Criptografia::hashToken($validador));
    }

    /**
     * Caminho da página do produto do aviso (o mesmo do catálogo: slug do nome e id).
     */
    public function getCaminhoProduto() {
        $produto = new ModelProduto();
        $produto->setId($this->idProduto);
        $produto->setNome($this->produto);
        return $produto->getCaminho();
    }

    /** Formato da API do aviso de reposição. */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "idVariacao" => (int) $this->idVariacao,
            "idProduto" => (int) $this->idProduto,
            "produto" => $this->produto,
            "caminho" => $this->getCaminhoProduto(),
            "cor" => $this->cor,
            "tamanho" => $this->tamanho,
            "situacao" => (int) $this->situacao,
            "criadoEm" => $this->criadoEm
        ];
    }

}
