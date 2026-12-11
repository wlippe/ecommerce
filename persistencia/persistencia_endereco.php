<?php

namespace Persistencia;

use Model\ModelEndereco;
use Utils\Query;

/**
 * Persistência dos endereços salvos do cliente. Todo acesso é pelo id do usuário dono.
 * @author Walter Felipe Bachmann
 * @since 28/11/2026
 */
class PersistenciaEndereco extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelEndereco::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "endereco";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_usuario", "idUsuario")->notNull()->foreignKey();
        $this->addColuna("apelido");
        $this->addColuna("cep")->notNull();
        $this->addColuna("logradouro")->notNull();
        $this->addColuna("numero")->notNull();
        $this->addColuna("complemento");
        $this->addColuna("bairro")->notNull();
        $this->addColuna("cidade")->notNull();
        $this->addColuna("uf")->notNull();
        $this->addColuna("padrao")->notNull();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
    }

    /**
     * Endereços do cliente, o padrão primeiro e depois do mais antigo ao mais novo ([] se não tem), ou null se deu erro.
     */
    public function getByUsuario($idUsuario) {
        return $this->getModelsBySql("SELECT * FROM endereco WHERE id_usuario = :id_usuario ORDER BY padrao DESC, id", [":id_usuario" => (int) $idUsuario]);
    }

    /**
     * O endereço só se for do cliente (de outro cliente ou inexistente = null; confira isErro).
     */
    public function getByUsuarioId($idUsuario, $id) {
        return $this->getModelBySql("SELECT * FROM endereco WHERE id = :id AND id_usuario = :id_usuario", [":id" => (int) $id, ":id_usuario" => (int) $idUsuario]);
    }

    /**
     * Apaga todos os endereços do cliente (exclusão da conta). Devolve false se deu erro.
     */
    public function removerPorUsuario($idUsuario) {
        $query = new Query();
        return $query->executeSql("DELETE FROM endereco WHERE id_usuario = :id_usuario", [":id_usuario" => (int) $idUsuario]);
    }

    /**
     * Quantos endereços o cliente tem, ou null se deu erro.
     */
    public function contarPorUsuario($idUsuario) {
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM endereco WHERE id_usuario = :id_usuario", [":id_usuario" => (int) $idUsuario]);
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"];
    }

    /**
     * Trava a linha do cliente (FOR UPDATE) para o limite de 5 e o padrão único valerem com requisições ao mesmo tempo.
     * Dentro de transação; devolve false se o cliente não existe ou deu erro.
     */
    public function bloquearUsuario($idUsuario) {
        $query = new Query();
        $linha = $query->fetch("SELECT id FROM usuario WHERE id = :id FOR UPDATE", [":id" => (int) $idUsuario]);
        return $linha !== null;
    }

    /**
     * Tira a marca de padrão dos outros endereços do cliente. Devolve false se deu erro.
     */
    public function desmarcarPadrao($idUsuario, $idManter) {
        $query = new Query();
        return $query->executeUpdate("UPDATE endereco SET padrao = 0 WHERE id_usuario = :id_usuario AND id <> :id AND padrao = 1",
            [":id_usuario" => (int) $idUsuario, ":id" => (int) $idManter]) !== null;
    }

    /**
     * Torna padrão o endereço mais antigo do cliente (depois de apagar o padrão). Devolve false se deu erro.
     */
    public function promoverMaisAntigo($idUsuario) {
        $query = new Query();
        return $query->executeUpdate("UPDATE endereco SET padrao = 1 WHERE id_usuario = :id_usuario ORDER BY id LIMIT 1",
            [":id_usuario" => (int) $idUsuario]) !== null;
    }

}
