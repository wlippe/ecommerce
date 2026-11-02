<?php

namespace App\Model;

/**
 * Modelo de usuário da aplicação.
 * @author Walter Felipe Bachmann
 * @since 19/07/2023
 */
class ModelUsuario {

    private $id;
    private $nome;
    private $email;
    private $senha;
    private $tipo;

    const TIPO_ADMIN   = 0;
    const TIPO_CLIENTE = 1;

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

    public function setNome($value) {
        $this->nome = $value;
    }

    public function getEmail() {
        return $this->email;
    }

    public function setEmail($email): void {
        $this->email = $email;
    }

    public function getSenha() {
        return $this->senha;
    }

    public function setSenha($value) {
        $this->senha = $value;
    }

    public function getTipo() {
        return $this->tipo;
    }

    public function setTipo($value) {
        $this->tipo = $value;
    }

    public function isAdmin() {
        return $this->getTipo() == self::TIPO_ADMIN;
    }

    public function isCliente() {
        return $this->getTipo() == self::TIPO_CLIENTE;
    }

    public function getTipoDescricao() {
        if ($this->isAdmin()) {
            return "Administrador";
        } else if ($this->isCliente()) {
            return "Cliente";
        }
        return "";
    }

}
