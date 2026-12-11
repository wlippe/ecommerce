<?php

namespace Persistencia;

use Model\ModelToken;
use Utils\DateUtils;
use Utils\Query;

/**
 * Persistência dos tokens de acesso ("Manter conectado", redefinição de senha e confirmação do e-mail).
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaToken extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelToken::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "token";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_usuario", "idUsuario")->notNull()->foreignKey();
        $this->addColuna("tipo")->notNull();
        $this->addColuna("seletor")->notNull();
        $this->addColuna("validador")->notNull();
        $this->addColuna("expira_em", "expiraEm")->notNull();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
    }

    /**
     * Cria um token do tipo para o usuário, válido por $minutos. Retorna o token para o usuário, ou null.
     */
    public function criar($idUsuario, $tipo, $minutos) {
        $token = new ModelToken();
        $token->setIdUsuario((int) $idUsuario);
        $token->setTipo((int) $tipo);
        $token->setExpiraEm(DateUtils::currentDateTimeMaisMinutos($minutos));
        $tokenPublico = $token->gerarTokenPublico();
        if ($this->insere($token) === null) {
            return null;
        }
        return $tokenPublico;
    }

    /**
     * Token recebido do usuário, se existir, for do tipo, não tiver expirado e o validador conferir; senão null.
     */
    public function getValido($tokenPublico, $tipo) {
        if (!ModelToken::isFormatoValido($tokenPublico)) {
            return null;
        }

        $sql = "SELECT * FROM token WHERE seletor = :seletor AND tipo = :tipo AND expira_em > NOW() ORDER BY id LIMIT 1";
        $token = $this->getModelBySql($sql, [
            ":seletor" => ModelToken::extrairSeletor($tokenPublico),
            ":tipo" => (int) $tipo
        ]);
        if ($token === null || !$token->isTokenPublicoValido($tokenPublico)) {
            return null;
        }
        return $token;
    }

    /**
     * Indica se já foi criado um token do tipo para o usuário nos últimos $minutos (evita reenvio em sequência).
     * Erro no banco conta como criado: na dúvida, não reenvia.
     */
    public function isCriadoRecentemente($idUsuario, $tipo, $minutos) {
        $sql = "SELECT 1 FROM token WHERE id_usuario = :id_usuario AND tipo = :tipo"
            . " AND criado_em >= NOW() - INTERVAL :minutos MINUTE LIMIT 1";
        $query = new Query();
        $linha = $query->fetch($sql, [
            ":id_usuario" => (int) $idUsuario,
            ":tipo" => (int) $tipo,
            ":minutos" => (int) $minutos
        ]);
        return $linha !== null || $query->isErro();
    }

    /**
     * Faz o token expirar em no máximo $minutos (nunca aumenta a validade). Usado ao trocar o token "Manter conectado".
     */
    public function encurtarValidade($token, $minutos) {
        $sql = "UPDATE token SET expira_em = LEAST(expira_em, NOW() + INTERVAL :minutos MINUTE) WHERE id = :id";
        $query = new Query();
        return $query->executeSql($sql, [":minutos" => (int) $minutos, ":id" => (int) $token->getId()]);
    }

    /**
     * Apaga os tokens do tipo do usuário (ex.: link de senha anterior ao gerar um novo).
     */
    public function removerPorUsuarioTipo($idUsuario, $tipo) {
        $query = new Query();
        return $query->executeSql("DELETE FROM token WHERE id_usuario = :id_usuario AND tipo = :tipo", [
            ":id_usuario" => (int) $idUsuario,
            ":tipo" => (int) $tipo
        ]);
    }

    /**
     * Apaga todos os tokens do usuário (após trocar a senha: desconecta os navegadores lembrados).
     */
    public function removerPorUsuario($idUsuario) {
        $query = new Query();
        return $query->executeSql("DELETE FROM token WHERE id_usuario = :id_usuario", [":id_usuario" => (int) $idUsuario]);
    }

    /** Apaga os tokens vencidos. */
    public function removerExpirados() {
        $query = new Query();
        return $query->executeSql("DELETE FROM token WHERE expira_em <= NOW()");
    }

}
