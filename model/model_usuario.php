<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Usuário da aplicação (administrador ou cliente); a senha guardada é sempre o hash.
 * @author Walter Felipe Bachmann
 * @since 19/07/2023
 */
class ModelUsuario implements JsonSerializable {

    const TIPO_ADMIN = 0;
    const TIPO_CLIENTE = 1;

    private $id;
    private $nome;
    private $email;
    private $senha;
    private $tipo = self::TIPO_CLIENTE;
    private $verificadoEm;
    private $criadoEm;

    public function getId() {
        return $this->id;
    }

    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    public function getNome() {
        return $this->nome;
    }

    public function setNome($nome) {
        $this->nome = $nome;
        return $this;
    }

    public function getEmail() {
        return $this->email;
    }

    public function setEmail($email) {
        $this->email = $email;
        return $this;
    }

    public function getSenha() {
        return $this->senha;
    }

    public function setSenha($senha) {
        $this->senha = $senha;
        return $this;
    }

    public function getTipo() {
        return $this->tipo;
    }

    public function setTipo($tipo) {
        $this->tipo = $tipo;
        return $this;
    }

    public function getVerificadoEm() {
        return $this->verificadoEm;
    }

    public function setVerificadoEm($verificadoEm) {
        $this->verificadoEm = $verificadoEm;
        return $this;
    }

    public function getCriadoEm() {
        return $this->criadoEm;
    }

    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /**
     * Só um tipo numérico igual a TIPO_ADMIN conta: null ou texto não viram 0 (admin) por engano.
     */
    public function isAdmin() {
        return is_numeric($this->tipo) && (int) $this->tipo === self::TIPO_ADMIN;
    }

    /**
     * Assinatura guardada na sessão: muda quando a senha muda, derrubando as sessões abertas com a senha antiga.
     */
    public function getAssinaturaSessao() {
        return hash("sha256", (string) $this->senha);
    }

    /**
     * Como no isAdmin, só um tipo numérico igual a TIPO_CLIENTE conta.
     */
    public function isCliente() {
        return is_numeric($this->tipo) && (int) $this->tipo === self::TIPO_CLIENTE;
    }

    /**
     * E-mail confirmado pelo link enviado no cadastro; o pedido da loja exige.
     */
    public function isVerificado() {
        return $this->verificadoEm !== null && $this->verificadoEm !== "";
    }

    public function getTipoDescricao() {
        if ($this->isAdmin()) {
            return "Administrador";
        }
        if ($this->isCliente()) {
            return "Cliente";
        }
        return "";
    }

    /**
     * Recorte para a auditoria (mapa campo => valor): nome, e-mail e tipo. Nunca a senha nem o hash.
     */
    public function getRecorteAuditoria() {
        return [
            "nome" => $this->nome,
            "email" => $this->email,
            "tipo" => $this->getTipoDescricao()
        ];
    }

    /**
     * Recorte da troca de senha para a auditoria: só registra que a senha mudou, nunca o valor nem o hash.
     */
    public static function getRecorteSenhaAuditoria() {
        return ["senha" => "alterada"];
    }

    /**
     * Formato da API: nunca inclui a senha nem o hash.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "nome" => $this->nome,
            "email" => $this->email,
            "tipo" => (int) $this->tipo,
            "tipoDescricao" => $this->getTipoDescricao(),
            "verificado" => $this->isVerificado()
        ];
    }

}
