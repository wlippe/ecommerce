<?php

namespace Model;

/**
 * Tentativa registrada para os limites por e-mail e IP: senha (login e senha atual), cadastro ou recuperação de senha.
 * Guarda e-mail informado, IP, dia e hora por 180 dias; as tentativas recentes bloqueiam novas por um tempo.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ModelLogin {

    const TIPO_LOGIN = 1;
    const TIPO_CADASTRO = 2;
    const TIPO_RECUPERACAO = 3;
    const MINUTOS_BLOQUEIO = 15;
    const LIMITE_POR_EMAIL_IP = 5;
    const LIMITE_POR_IP = 20;
    const MINUTOS_LIMITE_IP = 60;
    const LIMITE_CADASTRO_POR_IP = 5;
    const LIMITE_RECUPERACAO_POR_IP = 10;
    const DIAS_RETENCAO = 180;
    const CHANCE_LIMPEZA = 100;
    const TAMANHO_EMAIL = 150;

    private $id;
    private $email;
    private $ip;
    private $tipo = self::TIPO_LOGIN;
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

    public function getTipo() {
        return $this->tipo;
    }

    public function setTipo($tipo) {
        $this->tipo = $tipo;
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
     * Bloqueia após 5 falhas do mesmo e-mail no mesmo IP (desde o último sucesso dele) ou 20 falhas do IP na janela,
     * que nenhum sucesso zera. As contagens já incluem a tentativa atual; null (erro no banco) bloqueia.
     */
    public static function isBloqueado($falhasEmailIp, $falhasIp) {
        if ($falhasEmailIp === null || $falhasIp === null) {
            return true;
        }
        return $falhasEmailIp > self::LIMITE_POR_EMAIL_IP || $falhasIp > self::LIMITE_POR_IP;
    }

    /**
     * Mais de 5 cadastros do IP na última hora, contando o atual; null (erro no banco) bloqueia.
     */
    public static function isCadastroBloqueado($tentativasIp) {
        return self::isAcimaDoLimite($tentativasIp, self::LIMITE_CADASTRO_POR_IP);
    }

    /**
     * Mais de 10 pedidos de recuperação de senha do IP na última hora, contando o atual; null (erro no banco) bloqueia.
     */
    public static function isRecuperacaoBloqueada($tentativasIp) {
        return self::isAcimaDoLimite($tentativasIp, self::LIMITE_RECUPERACAO_POR_IP);
    }

    /**
     * Sorteio barato (1 em 100 tentativas) que decide quando apagar o histórico mais antigo que 180 dias.
     */
    public static function isHoraDeLimpar() {
        return mt_rand(1, self::CHANCE_LIMPEZA) === 1;
    }

    private static function isAcimaDoLimite($total, $limite) {
        if ($total === null) {
            return true;
        }
        return $total > $limite;
    }

}
