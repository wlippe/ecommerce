<?php

namespace Persistencia;

use Model\ModelRastreio;
use Utils\Log;

/**
 * Persistência dos eventos de rastreio das etiquetas (E29). Os eventos só são inseridos (registrar, sem repetir código e data),
 * na transação com o pedido travado; nunca se alteram nem se apagam.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class PersistenciaRastreio extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelRastreio::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "rastreio";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_entrega", "idEntrega")->notNull()->foreignKey();
        $this->addColuna("situacao")->notNull();
        $this->addColuna("descricao")->notNull();
        $this->addColuna("localidade");
        $this->addColuna("ocorrido_em", "ocorridoEm")->notNull();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
    }

    /** Recusado: o evento de rastreio nunca é alterado depois de gravado. */
    public function altera($model) {
        Log::erro("Tentativa de alterar um evento de rastreio pelo altera.");
        return false;
    }

    /**
     * Eventos da etiqueta em ordem cronológica ([] se nenhum), ou null se deu erro.
     */
    public function getByEntrega($idEntrega) {
        $sql = "SELECT * FROM rastreio WHERE id_entrega = :id_entrega ORDER BY ocorrido_em, id";
        return $this->getModelsBySql($sql, [":id_entrega" => (int) $idEntrega]);
    }

    /**
     * Insere os eventos (ModelRastreio) que a etiqueta ainda não tem (mesmo código e data = repetido). Chamar com o pedido
     * travado. Devolve quantos entraram, ou null se deu erro.
     */
    public function registrar($idEntrega, $eventos) {
        $gravados = $this->getByEntrega($idEntrega);
        if ($gravados === null) {
            return null;
        }
        $chaves = [];
        foreach ($gravados as $gravado) {
            $chaves[$gravado->getChave()] = true;
        }
        $novos = 0;
        foreach ($eventos as $evento) {
            if (isset($chaves[$evento->getChave()])) {
                continue;
            }
            $evento->setIdEntrega((int) $idEntrega);
            if ($this->insere($evento) === null) {
                return null;
            }
            $chaves[$evento->getChave()] = true;
            $novos++;
        }
        return $novos;
    }

}
