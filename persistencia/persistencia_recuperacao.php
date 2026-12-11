<?php

namespace Persistencia;

use Model\ModelRecuperacao;
use Utils\Query;

/**
 * Persistência dos códigos de recuperação da verificação em duas etapas (só o hash).
 * @author Walter Felipe Bachmann
 * @since 09/11/2026
 */
class PersistenciaRecuperacao extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelRecuperacao::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "recuperacao";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_usuario", "idUsuario")->notNull()->foreignKey();
        $this->addColuna("codigo")->notNull();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
    }

    /**
     * Troca os códigos do usuário pelos novos (lista em texto; grava só o hash). Chamar dentro de transação.
     */
    public function substituir($idUsuario, $codigos) {
        if (!$this->removerPorUsuario($idUsuario)) {
            return false;
        }
        foreach ($codigos as $codigo) {
            $recuperacao = new ModelRecuperacao();
            $recuperacao->setIdUsuario((int) $idUsuario);
            $recuperacao->setCodigo(ModelRecuperacao::gerarHash($codigo));
            if ($recuperacao->getCodigo() === null || $this->insere($recuperacao) === null) {
                return false;
            }
        }
        return true;
    }

    /**
     * Gasta o código (apaga) num único DELETE: 1 se era do usuário e foi apagado, 0 se não existe (ou já foi usado), null se deu erro.
     */
    public function gastar($idUsuario, $codigo) {
        $hash = ModelRecuperacao::gerarHash($codigo);
        if ($hash === null) {
            return 0;
        }
        $query = new Query();
        return $query->executeUpdate("DELETE FROM recuperacao WHERE id_usuario = :id_usuario AND codigo = :codigo LIMIT 1", [
            ":id_usuario" => (int) $idUsuario,
            ":codigo" => $hash
        ]);
    }

    /** Apaga todos os registros do usuário. */
    public function removerPorUsuario($idUsuario) {
        $query = new Query();
        return $query->executeSql("DELETE FROM recuperacao WHERE id_usuario = :id_usuario", [":id_usuario" => (int) $idUsuario]);
    }

}
