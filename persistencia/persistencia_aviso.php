<?php

namespace Persistencia;

use Model\ModelAviso;
use Model\ModelToken;
use Utils\Query;

/**
 * Persistência dos avisos de reposição. A situação muda só por UPDATE condicional (pendente → enviado ou cancelado), então
 * dois envios ou dois cliques nunca contam duas vezes; o índice único da expressão deixa um só aviso pendente por cliente e variação.
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class PersistenciaAviso extends PersistenciaPadrao {

    // Nome, cor e tamanho vêm do JOIN das listas; não existem na tabela.
    const SELECT_COM_PRODUTO = "SELECT a.*, p.id AS id_produto, p.nome AS produto, c.nome AS cor, t.nome AS tamanho FROM aviso a"
        . " INNER JOIN variacao v ON v.id = a.id_variacao INNER JOIN produto p ON p.id = v.id_produto"
        . " INNER JOIN cor c ON c.id = v.id_cor INNER JOIN tamanho t ON t.id = v.id_tamanho";

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelAviso::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "aviso";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_variacao", "idVariacao")->notNull()->foreignKey();
        $this->addColuna("id_usuario", "idUsuario")->notNull()->foreignKey();
        $this->addColuna("email")->notNull();
        $this->addColuna("seletor")->notNull();
        $this->addColuna("validador")->notNull();
        $this->addColuna("situacao")->notNull();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        $this->addColuna("enviado_em", "enviadoEm")->somenteLeitura();
        $this->addColuna("id_produto", "idProduto")->somenteLeitura();
        $this->addColuna("produto")->somenteLeitura();
        $this->addColuna("cor")->somenteLeitura();
        $this->addColuna("tamanho")->somenteLeitura();
    }

    /**
     * Avisos pendentes do cliente com produto, cor e tamanho, do mais novo ao mais antigo ([] se nenhum), ou null se deu erro.
     */
    public function getPendentesDoUsuario($idUsuario) {
        $sql = self::SELECT_COM_PRODUTO . " WHERE a.id_usuario = :id_usuario AND a.situacao = :pendente ORDER BY a.id DESC";
        return $this->getModelsBySql($sql, [":id_usuario" => (int) $idUsuario, ":pendente" => ModelAviso::SITUACAO_PENDENTE]);
    }

    /**
     * O aviso pendente do cliente para a variação, com produto, cor e tamanho, ou null (confira isErro).
     */
    public function getPendente($idUsuario, $idVariacao) {
        $sql = self::SELECT_COM_PRODUTO . " WHERE a.id_usuario = :id_usuario AND a.id_variacao = :id_variacao AND a.situacao = :pendente";
        return $this->getModelBySql($sql, [":id_usuario" => (int) $idUsuario, ":id_variacao" => (int) $idVariacao, ":pendente" => ModelAviso::SITUACAO_PENDENTE]);
    }

    /**
     * Quantos avisos pendentes o cliente tem, ou null se deu erro.
     */
    public function contarPendentes($idUsuario) {
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM aviso WHERE id_usuario = :id_usuario AND situacao = :pendente",
            [":id_usuario" => (int) $idUsuario, ":pendente" => ModelAviso::SITUACAO_PENDENTE]);
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"];
    }

    /**
     * Trava a linha do cliente (FOR UPDATE) para o limite de pendentes valer com requisições ao mesmo tempo. Dentro de
     * transação; devolve false se o cliente não existe ou deu erro.
     */
    public function bloquearUsuario($idUsuario) {
        $query = new Query();
        $linha = $query->fetch("SELECT id FROM usuario WHERE id = :id FOR UPDATE", [":id" => (int) $idUsuario]);
        return $linha !== null;
    }

    /**
     * Trava (FOR UPDATE, em id crescente) os avisos pendentes da variação, no máximo $limite por vez; o que passar do lote fica
     * pendente para a próxima entrada. Dentro de transação, com a variação já travada. null se deu erro.
     */
    public function bloquearPendentesDaVariacao($idVariacao, $limite) {
        $sql = "SELECT * FROM aviso WHERE id_variacao = :id_variacao AND situacao = :pendente ORDER BY id LIMIT :limite FOR UPDATE";
        return $this->getModelsBySql($sql, [":id_variacao" => (int) $idVariacao, ":pendente" => ModelAviso::SITUACAO_PENDENTE, ":limite" => (int) $limite]);
    }

    /**
     * Passa o aviso de pendente a enviado e grava o novo hash do validador (o token do e-mail). 1 linha = este processo é o
     * dono do envio; 0 = já foi enviado ou cancelado; null se deu erro.
     */
    public function marcarEnviado($id, $validador) {
        $query = new Query();
        return $query->executeUpdate("UPDATE aviso SET situacao = :enviado, enviado_em = NOW(), validador = :validador WHERE id = :id AND situacao = :pendente",
            [":enviado" => ModelAviso::SITUACAO_ENVIADO, ":validador" => $validador, ":id" => (int) $id, ":pendente" => ModelAviso::SITUACAO_PENDENTE]);
    }

    /**
     * Cancela o aviso pendente do próprio cliente. 1 = cancelou; 0 = não existe, é de outro cliente ou já saiu de pendente; null se deu erro.
     */
    public function cancelarDoUsuario($idUsuario, $id) {
        $query = new Query();
        return $query->executeUpdate("UPDATE aviso SET situacao = :cancelado WHERE id = :id AND id_usuario = :id_usuario AND situacao = :pendente",
            [":cancelado" => ModelAviso::SITUACAO_CANCELADO, ":id" => (int) $id, ":id_usuario" => (int) $idUsuario, ":pendente" => ModelAviso::SITUACAO_PENDENTE]);
    }

    /**
     * Cancela todos os avisos pendentes do cliente (descadastro pelo link do e-mail). Devolve quantos cancelou, ou null se deu erro.
     */
    public function cancelarPendentesDoUsuario($idUsuario) {
        $query = new Query();
        return $query->executeUpdate("UPDATE aviso SET situacao = :cancelado WHERE id_usuario = :id_usuario AND situacao = :pendente",
            [":cancelado" => ModelAviso::SITUACAO_CANCELADO, ":id_usuario" => (int) $idUsuario, ":pendente" => ModelAviso::SITUACAO_PENDENTE]);
    }

    /**
     * Aviso do token recebido (pendente ou enviado: o link do e-mail vem de um aviso enviado; cancelado vale como link usado),
     * se o formato e o validador conferem; senão null (confira isErro).
     */
    public function getPorToken($tokenPublico) {
        if (!ModelToken::isFormatoValido($tokenPublico)) {
            return null;
        }
        $aviso = $this->getModelBySql("SELECT * FROM aviso WHERE seletor = :seletor AND situacao <> :cancelado",
            [":seletor" => ModelToken::extrairSeletor($tokenPublico), ":cancelado" => ModelAviso::SITUACAO_CANCELADO]);
        if ($aviso === null || !$aviso->isTokenPublicoValido($tokenPublico)) {
            return null;
        }
        return $aviso;
    }

    /**
     * Todos os avisos do cliente, de qualquer situação, com produto, cor e tamanho, do mais antigo ao mais novo (exportação, LGPD).
     * null se deu erro.
     */
    public function getTodosDoUsuario($idUsuario) {
        return $this->getModelsBySql(self::SELECT_COM_PRODUTO . " WHERE a.id_usuario = :id_usuario ORDER BY a.id", [":id_usuario" => (int) $idUsuario]);
    }

    /**
     * Passa os avisos pendentes do cliente para o e-mail novo (troca de e-mail confirmada). null se deu erro.
     */
    public function trocarEmailPendentes($idUsuario, $email) {
        $query = new Query();
        return $query->executeUpdate("UPDATE aviso SET email = :email WHERE id_usuario = :id_usuario AND situacao = :pendente",
            [":email" => $email, ":id_usuario" => (int) $idUsuario, ":pendente" => ModelAviso::SITUACAO_PENDENTE]);
    }

    /**
     * Se o e-mail ainda tem aviso de reposição não cancelado (pendente ou enviado) de uma conta não excluída. null se deu erro.
     */
    public function isAtivoPorEmail($email) {
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM aviso a INNER JOIN usuario u ON u.id = a.id_usuario"
            . " WHERE a.email = :email AND a.situacao <> :cancelado AND u.excluido_em IS NULL",
            [":email" => $email, ":cancelado" => ModelAviso::SITUACAO_CANCELADO]);
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"] > 0;
    }

    /**
     * Apaga todos os avisos do cliente (exclusão da conta). Devolve false se deu erro.
     */
    public function removerPorUsuario($idUsuario) {
        $query = new Query();
        return $query->executeSql("DELETE FROM aviso WHERE id_usuario = :id_usuario", [":id_usuario" => (int) $idUsuario]);
    }

}
