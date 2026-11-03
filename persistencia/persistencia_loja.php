<?php

namespace Persistencia;

use Model\ModelLoja;

/**
 * Persistência dos dados da loja (registro único).
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaLoja extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelLoja::class;
    }

    public function getTable() {
        return "loja";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("nome")->notNull();
        $this->addColuna("localizacao");
        $this->addColuna("logo");
        $this->addColuna("cor_principal", "corPrincipal")->notNull();
        $this->addColuna("filtro_busca", "filtroBusca")->notNull();
        $this->addColuna("filtro_tamanho", "filtroTamanho")->notNull();
        $this->addColuna("filtro_modelo", "filtroModelo")->notNull();
        $this->addColuna("filtro_cor", "filtroCor")->notNull();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
    }

    /**
     * Retorna a loja (o primeiro registro), ou null se ainda não existe.
     */
    public function getAtual() {
        return $this->getModelBySql("SELECT * FROM loja ORDER BY id LIMIT 1");
    }

    /**
     * Loja para as telas e e-mails: sem registro (ou com erro no banco), usa nome e cor padrão.
     */
    public function getAtualOuPadrao() {
        $loja = $this->getAtual();
        if ($loja === null) {
            return new ModelLoja();
        }
        return $loja;
    }

}
