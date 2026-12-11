<?php

namespace Persistencia;

use Model\ModelLogin;
use Utils\Query;

/**
 * Persistência do histórico de tentativas (senha, cadastro e recuperação), usado nos limites por e-mail e IP.
 * As datas são comparadas no próprio banco (NOW()), o mesmo relógio que grava criado_em.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaLogin extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelLogin::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "login";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("email")->notNull();
        $this->addColuna("ip")->notNull();
        $this->addColuna("tipo")->notNull();
        $this->addColuna("sucesso")->notNull();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
    }

    /**
     * Falhas de senha do e-mail no IP dentro da janela de bloqueio, contadas a partir do último sucesso do par.
     */
    public function contarFalhasRecentesPorEmailIp($email, $ip) {
        $sql = "SELECT COUNT(*) AS total FROM login"
            . " WHERE email = :email AND ip = :ip AND tipo = :tipo AND sucesso = 0"
            . " AND criado_em >= NOW() - INTERVAL :minutos MINUTE"
            . " AND id > (SELECT COALESCE(MAX(id), 0) FROM login"
            . " WHERE email = :email_sucesso AND ip = :ip_sucesso AND tipo = :tipo_sucesso AND sucesso = 1)";
        return $this->contar($sql, [
            ":email" => (string) $email,
            ":ip" => (string) $ip,
            ":tipo" => ModelLogin::TIPO_LOGIN,
            ":minutos" => ModelLogin::MINUTOS_BLOQUEIO,
            ":email_sucesso" => (string) $email,
            ":ip_sucesso" => (string) $ip,
            ":tipo_sucesso" => ModelLogin::TIPO_LOGIN
        ]);
    }

    /**
     * Falhas de senha do IP, em qualquer e-mail, dentro da janela de bloqueio. Nenhum sucesso zera: login numa conta
     * própria não libera mais testes contra outros e-mails.
     */
    public function contarFalhasRecentesPorIp($ip) {
        $sql = "SELECT COUNT(*) AS total FROM login"
            . " WHERE ip = :ip AND tipo = :tipo AND sucesso = 0"
            . " AND criado_em >= NOW() - INTERVAL :minutos MINUTE";
        return $this->contar($sql, [
            ":ip" => (string) $ip,
            ":tipo" => ModelLogin::TIPO_LOGIN,
            ":minutos" => ModelLogin::MINUTOS_BLOQUEIO
        ]);
    }

    /**
     * Tentativas do tipo (cadastro ou recuperação) feitas pelo IP na última hora, com sucesso ou não.
     */
    public function contarRecentesPorIpTipo($ip, $tipo) {
        $sql = "SELECT COUNT(*) AS total FROM login"
            . " WHERE ip = :ip AND tipo = :tipo"
            . " AND criado_em >= NOW() - INTERVAL :minutos MINUTE";
        return $this->contar($sql, [
            ":ip" => (string) $ip,
            ":tipo" => (int) $tipo,
            ":minutos" => ModelLogin::MINUTOS_LIMITE_IP
        ]);
    }

    /**
     * Apaga o histórico mais antigo que o período de retenção (180 dias).
     */
    public function removerAntigos() {
        $query = new Query();
        return $query->executeSql("DELETE FROM login WHERE criado_em < NOW() - INTERVAL :dias DAY", [
            ":dias" => ModelLogin::DIAS_RETENCAO
        ]);
    }

    /**
     * Executa um SELECT COUNT(*) AS total e devolve o número, ou null se deu erro no banco.
     */
    private function contar($sql, $parametros) {
        $query = new Query();
        $linha = $query->fetch($sql, $parametros);
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"];
    }

}
