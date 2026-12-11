<?php

namespace Persistencia;

use Model\ModelFoto;

/**
 * Persistência das fotos das devoluções (E45) e das avaliações (E54): só o nome do arquivo gerado no servidor; o arquivo fica na
 * pasta privada. Cada foto é de uma devolução ou de uma avaliação (a outra chave fica NULL).
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class PersistenciaFoto extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelFoto::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "foto";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_devolucao", "idDevolucao")->foreignKey();
        $this->addColuna("id_avaliacao", "idAvaliacao")->foreignKey();
        $this->addColuna("arquivo")->notNull();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
    }

    /**
     * Fotos da devolução na ordem do envio ([] se nenhuma), ou null se deu erro.
     */
    public function getByDevolucao($idDevolucao) {
        return $this->getModelsBySql("SELECT * FROM foto WHERE id_devolucao = :id_devolucao ORDER BY id", [":id_devolucao" => (int) $idDevolucao]);
    }

    /**
     * Fotos das avaliações dadas, agrupadas pelo id da avaliação (cada lista na ordem do envio); null se deu erro.
     */
    public function getAgrupadasPorAvaliacao($idsAvaliacao) {
        $mapa = [];
        if (empty($idsAvaliacao)) {
            return $mapa;
        }
        $parametros = $this->getParametrosIds($idsAvaliacao);
        $fotos = $this->getModelsBySql("SELECT * FROM foto WHERE id_avaliacao IN (" . implode(", ", array_keys($parametros)) . ") ORDER BY id", $parametros);
        if ($fotos === null) {
            return null;
        }
        foreach ($fotos as $foto) {
            $mapa[(int) $foto->getIdAvaliacao()][] = $foto;
        }
        return $mapa;
    }

}
