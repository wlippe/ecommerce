<?php

namespace Persistencia;

use Model\ModelMensagem;
use Model\ModelUsuario;
use Utils\Query;

/**
 * Persistência das mensagens dos chamados. Só se insere: a mensagem nunca é alterada nem apagada.
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class PersistenciaMensagem extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelMensagem::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "mensagem";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_chamado", "idChamado")->notNull()->foreignKey();
        $this->addColuna("id_usuario", "idUsuario")->notNull()->foreignKey();
        $this->addColuna("texto")->notNull();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        // Vêm do JOIN com usuario no getByChamado; não existem na tabela.
        $this->addColuna("autor")->somenteLeitura();
        $this->addColuna("autor_tipo", "autorTipo")->somenteLeitura();
    }

    /**
     * Mensagens do chamado em ordem cronológica, com o nome e o tipo do autor ([] se nenhuma), ou null se deu erro.
     */
    public function getByChamado($idChamado) {
        $sql = "SELECT m.*, u.nome AS autor, u.tipo AS autor_tipo FROM mensagem m INNER JOIN usuario u ON u.id = m.id_usuario"
            . " WHERE m.id_chamado = :id_chamado ORDER BY m.criado_em, m.id";
        return $this->getModelsBySql($sql, [":id_chamado" => (int) $idChamado]);
    }

    /**
     * Quantas mensagens o cliente já mandou no chamado (para o limite contra abuso), ou null se deu erro.
     */
    public function contarDoCliente($idChamado) {
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM mensagem m INNER JOIN usuario u ON u.id = m.id_usuario"
            . " WHERE m.id_chamado = :id_chamado AND u.tipo = :tipo",
            [":id_chamado" => (int) $idChamado, ":tipo" => ModelUsuario::TIPO_CLIENTE]);
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"];
    }

}
