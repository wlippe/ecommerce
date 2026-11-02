<?php

namespace Persistencia;

use Model\ModelTentativaLogin;
use Utils\Query;

/**
 * Persistência das tentativas de login que falharam (limite de tentativas).
 * As datas são comparadas no próprio banco (NOW()), o mesmo relógio que grava criado_em.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaTentativaLogin extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelTentativaLogin::class;
    }

    public function getTable() {
        return "tentativa_login";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("email")->notNull();
        $this->addColuna("ip")->notNull();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
    }

    /**
     * Quantidade de falhas do e-mail no IP dentro da janela de bloqueio.
     */
    public function contarRecentesPorEmailIp($email, $ip) {
        $sql = "SELECT COUNT(*) AS total FROM tentativa_login"
            . " WHERE email = :email AND ip = :ip AND criado_em >= NOW() - INTERVAL :minutos MINUTE";
        return $this->contar($sql, [
            ":email" => (string) $email,
            ":ip" => (string) $ip,
            ":minutos" => ModelTentativaLogin::MINUTOS_BLOQUEIO
        ]);
    }

    /**
     * Quantidade de falhas do IP, em qualquer e-mail, dentro da janela de bloqueio.
     */
    public function contarRecentesPorIp($ip) {
        $sql = "SELECT COUNT(*) AS total FROM tentativa_login"
            . " WHERE ip = :ip AND criado_em >= NOW() - INTERVAL :minutos MINUTE";
        return $this->contar($sql, [
            ":ip" => (string) $ip,
            ":minutos" => ModelTentativaLogin::MINUTOS_BLOQUEIO
        ]);
    }

    /**
     * Apaga as falhas do e-mail no IP (após um login com sucesso).
     */
    public function removerPorEmailIp($email, $ip) {
        $query = new Query();
        return $query->executeSql("DELETE FROM tentativa_login WHERE email = :email AND ip = :ip", [
            ":email" => (string) $email,
            ":ip" => (string) $ip
        ]);
    }

    /**
     * Apaga as falhas que já saíram da janela de bloqueio, para a tabela não crescer sem limite.
     */
    public function removerAntigas() {
        $query = new Query();
        return $query->executeSql("DELETE FROM tentativa_login WHERE criado_em < NOW() - INTERVAL :minutos MINUTE", [
            ":minutos" => ModelTentativaLogin::MINUTOS_BLOQUEIO
        ]);
    }

    /**
     * Executa um SELECT COUNT(*) AS total e devolve o número (0 se falhar).
     */
    private function contar($sql, $parametros) {
        $query = new Query();
        $linha = $query->fetch($sql, $parametros);
        if ($linha === null) {
            return 0;
        }
        return (int) $linha["total"];
    }

}
