<?php

namespace Model;

/**
 * Tentativa registrada para os limites por e-mail e IP: senha (login e senha atual), cadastro, recuperação de senha ou inscrição na newsletter.
 * Guarda e-mail informado, IP, dia e hora por 180 dias; as tentativas recentes bloqueiam novas por um tempo.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ModelLogin {

    const TIPO_LOGIN = 1;
    const TIPO_CADASTRO = 2;
    const TIPO_RECUPERACAO = 3;
    const TIPO_NEWSLETTER = 4;
    const MINUTOS_BLOQUEIO = 15;
    const LIMITE_POR_EMAIL_IP = 5;
    const LIMITE_POR_IP = 20;
    const MINUTOS_LIMITE_IP = 60;
    const LIMITE_CADASTRO_POR_IP = 5;
    const LIMITE_RECUPERACAO_POR_IP = 10;
    const LIMITE_NEWSLETTER_POR_IP = 5;
    const DIAS_RETENCAO = 180;
    const CHANCE_LIMPEZA = 100;
    const TAMANHO_EMAIL = 150;

    private $id;
    private $email;
    private $ip;
    private $tipo = self::TIPO_LOGIN;
    private $sucesso = false;
    private $criadoEm;

    /** Retorna o id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Retorna o e-mail. */
    public function getEmail() {
        return $this->email;
    }

    /** Define o e-mail. */
    public function setEmail($email) {
        $this->email = $email;
        return $this;
    }

    /** Retorna o IP de origem. */
    public function getIp() {
        return $this->ip;
    }

    /** Define o IP de origem. */
    public function setIp($ip) {
        $this->ip = $ip;
        return $this;
    }

    /** Retorna o tipo. */
    public function getTipo() {
        return $this->tipo;
    }

    /** Define o tipo. */
    public function setTipo($tipo) {
        $this->tipo = $tipo;
        return $this;
    }

    /** Indica se a tentativa deu certo. */
    public function getSucesso() {
        return $this->sucesso;
    }

    /** Define se a tentativa deu certo. */
    public function setSucesso($sucesso) {
        $this->sucesso = (bool) $sucesso;
        return $this;
    }

    /** Retorna a data e hora de criação (AAAA-MM-DD HH:MM:SS). */
    public function getCriadoEm() {
        return $this->criadoEm;
    }

    /** Define a data e hora de criação (AAAA-MM-DD HH:MM:SS). */
    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /** Indica se a tentativa deu certo. */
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
     * Mais de 5 inscrições na newsletter do IP na última hora, contando a atual; null (erro no banco) bloqueia.
     */
    public static function isNewsletterBloqueada($tentativasIp) {
        return self::isAcimaDoLimite($tentativasIp, self::LIMITE_NEWSLETTER_POR_IP);
    }

    /**
     * Sorteio barato (1 em 100 tentativas) que decide quando apagar o histórico mais antigo que 180 dias.
     */
    public static function isHoraDeLimpar() {
        return mt_rand(1, self::CHANCE_LIMPEZA) === 1;
    }

    /** Indica se o total passou do limite; contagem nula (erro no banco) conta como acima, por segurança. */
    private static function isAcimaDoLimite($total, $limite) {
        if ($total === null) {
            return true;
        }
        return $total > $limite;
    }

}
