<?php

namespace Persistencia;

use Model\ModelBanner;

/**
 * Persistência do banner da vitrine (registro único).
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaBanner extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelBanner::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "banner";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("etiqueta")->notNull();
        $this->addColuna("titulo")->notNull();
        $this->addColuna("texto")->notNull();
        $this->addColuna("exibir")->notNull();
        $this->addColuna("cor_inicial", "corInicial")->notNull();
        $this->addColuna("cor_final", "corFinal")->notNull();
        $this->addColuna("seguir_inicial", "seguirInicial")->notNull();
        $this->addColuna("percentual_inicial", "percentualInicial")->notNull();
        $this->addColuna("seguir_final", "seguirFinal")->notNull();
        $this->addColuna("percentual_final", "percentualFinal")->notNull();
        $this->addColuna("altura")->notNull();
        $this->addColuna("tamanho_etiqueta", "tamanhoEtiqueta")->notNull();
        $this->addColuna("tamanho_titulo", "tamanhoTitulo")->notNull();
        $this->addColuna("tamanho_texto", "tamanhoTexto")->notNull();
        $this->addColuna("negrito_etiqueta", "negritoEtiqueta")->notNull();
        $this->addColuna("negrito_titulo", "negritoTitulo")->notNull();
        $this->addColuna("negrito_texto", "negritoTexto")->notNull();
        $this->addColuna("italico_etiqueta", "italicoEtiqueta")->notNull();
        $this->addColuna("italico_titulo", "italicoTitulo")->notNull();
        $this->addColuna("italico_texto", "italicoTexto")->notNull();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
    }

    /**
     * Retorna o banner da loja (o primeiro registro), ou null se ainda não existe.
     */
    public function getAtual() {
        return $this->getModelBySql("SELECT * FROM banner ORDER BY id LIMIT 1");
    }

}
