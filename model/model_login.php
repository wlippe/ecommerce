<?php

namespace Model;

/**
 * Registro de cada login no painel (com sucesso ou não): e-mail informado, IP, dia e hora.
 * As falhas recentes bloqueiam novas tentativas por um tempo.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ModelLogin {

    const MINUTOS_BLOQUEIO = 15;
    const LIMITE_POR_EMAIL_IP = 5;
    const LIMITE_POR_IP = 20;
    const TAMANHO_EMAIL = 150;

    private $id;
    private $email;
    private $ip;
    private $sucesso = false;
    private $criadoEm;

    public function getId() {
        return $this->id;
    }

    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    public function getEmail() {
        return $this->email;
    }

    public function setEmail($email) {
        $this->email = $email;
        return $this;
    }

    public function getIp() {
        return $this->ip;
    }

    public function setIp($ip) {
        $this->ip = $ip;
        return $this;
    }

    public function getSucesso() {
        return $this->sucesso;
    }

    public function setSucesso($sucesso) {
        $this->sucesso = (bool) $sucesso;
        return $this;
    }

    public function getCriadoEm() {
        return $this->criadoEm;
    }

    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    public function isSucesso() {
        return $this->sucesso === true;
    }

    /**
     * Bloqueia após 5 falhas do mesmo e-mail no mesmo IP, ou 20 falhas do IP em qualquer e-mail.
     * O limite por par (e não só por e-mail) evita que terceiros travem a conta do administrador.
     */
    public static function isBloqueado($falhasEmailIp, $falhasIp) {
        return $falhasEmailIp >= self::LIMITE_POR_EMAIL_IP || $falhasIp >= self::LIMITE_POR_IP;
    }

}
