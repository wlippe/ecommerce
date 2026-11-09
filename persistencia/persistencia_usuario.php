<?php

namespace Persistencia;

use Model\ModelUsuario;
use Utils\Query;

/**
 * Persistência dos usuários.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaUsuario extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelUsuario::class;
    }

    public function getTable() {
        return "usuario";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("nome")->notNull();
        $this->addColuna("email")->notNull();
        $this->addColuna("senha")->notNull();
        $this->addColuna("tipo")->notNull();
        // Só o marcarVerificado grava: o altera (nome, senha) nunca desfaz a confirmação feita em outra requisição.
        $this->addColuna("verificado_em", "verificadoEm")->somenteLeitura();
        // Duas etapas: só ativarTotp, desativarTotp e registrarPassoTotp gravam; o altera nunca volta o último passo aceito.
        $this->addColuna("totp_segredo", "totpSegredo")->somenteLeitura();
        $this->addColuna("totp_ativo_em", "totpAtivoEm")->somenteLeitura();
        $this->addColuna("totp_passo", "totpPasso")->somenteLeitura();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
    }

    /**
     * Grava o segredo cifrado, a data de ativação e o passo do código que confirmou a ativação (todos já no model).
     */
    public function ativarTotp($usuario) {
        $sql = "UPDATE usuario SET totp_segredo = :segredo, totp_ativo_em = :ativo_em, totp_passo = :passo WHERE id = :id";
        $query = new Query();
        $linhas = $query->executeUpdate($sql, [
            ":segredo" => $usuario->getTotpSegredo(),
            ":ativo_em" => $usuario->getTotpAtivoEm(),
            ":passo" => (int) $usuario->getTotpPasso(),
            ":id" => (int) $usuario->getId()
        ]);
        return $linhas === 1;
    }

    public function desativarTotp($idUsuario) {
        $sql = "UPDATE usuario SET totp_segredo = NULL, totp_ativo_em = NULL, totp_passo = NULL WHERE id = :id";
        $query = new Query();
        return $query->executeUpdate($sql, [":id" => (int) $idUsuario]) === 1;
    }

    /**
     * Guarda o passo do código aceito só se for posterior ao último (num único UPDATE, então duas requisições com o mesmo
     * código não passam juntas). Devolve 1 se gravou, 0 se o passo já foi usado e null se deu erro.
     */
    public function registrarPassoTotp($idUsuario, $passo) {
        $sql = "UPDATE usuario SET totp_passo = :passo WHERE id = :id AND totp_ativo_em IS NOT NULL"
            . " AND (totp_passo IS NULL OR totp_passo < :passo_anterior)";
        $query = new Query();
        return $query->executeUpdate($sql, [
            ":passo" => (int) $passo,
            ":passo_anterior" => (int) $passo,
            ":id" => (int) $idUsuario
        ]);
    }

    /**
     * Busca o usuário pelo e-mail (login e verificação de duplicado).
     */
    public function getByEmail($email) {
        return $this->getModelByColumnValue("email", $email);
    }

    /**
     * Usuários que têm registros na auditoria, por nome (para o filtro de autor do painel); [] se nenhum, null se deu erro.
     */
    public function getAutoresDaAuditoria() {
        $sql = "SELECT u.* FROM usuario u WHERE EXISTS (SELECT 1 FROM auditoria a WHERE a.id_usuario = u.id) ORDER BY u.nome, u.id";
        return $this->getModelsBySql($sql);
    }

    /**
     * Grava a confirmação do e-mail (agora, pelo relógio do banco); a primeira confirmação é mantida.
     */
    public function marcarVerificado($idUsuario) {
        $query = new Query();
        return $query->executeSql("UPDATE usuario SET verificado_em = COALESCE(verificado_em, NOW()) WHERE id = :id", [
            ":id" => (int) $idUsuario
        ]);
    }

}
