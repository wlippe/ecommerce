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

    public function isCliente() {
        return (int) $this->tipo === self::TIPO_CLIENTE;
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
     * Formato da API: nunca inclui a senha nem o hash.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "nome" => $this->nome,
            "email" => $this->email,
            "tipo" => (int) $this->tipo,
            "tipoDescricao" => $this->getTipoDescricao()
        ];
    }

}
