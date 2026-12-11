<?php

namespace Utils;

/**
 * Especificações da coluna de uma tabela do banco de dados, usadas pela PersistenciaPadrao.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class Coluna {

    private $nomeBanco;
    private $nomeModel;
    private $tamanho = null;
    private $notNull = false;
    private $primaryKey = false;
    private $foreignKey = false;
    private $autoIncrement = false;
    private $somenteLeitura = false;

    /** Devolve o nome da coluna no banco. */
    public function getNomeBanco() {
        return $this->nomeBanco;
    }

    /** Define o nome da coluna no banco e devolve o próprio objeto. */
    public function setNomeBanco($nomeBanco) {
        $this->nomeBanco = $nomeBanco;
        return $this;
    }

    /** Devolve o nome da propriedade no model. */
    public function getNomeModel() {
        return $this->nomeModel;
    }

    /** Define o nome da propriedade no model e devolve o próprio objeto. */
    public function setNomeModel($nomeModel) {
        $this->nomeModel = $nomeModel;
        return $this;
    }

    /** Devolve o tamanho máximo da coluna. */
    public function getTamanho() {
        return $this->tamanho;
    }

    /** Define o tamanho máximo da coluna e devolve o próprio objeto. */
    public function setTamanho($tamanho) {
        $this->tamanho = $tamanho;
        return $this;
    }

    /** Marca a coluna como obrigatória. */
    public function notNull() {
        $this->notNull = true;
        return $this;
    }

    /** Indica se a coluna é obrigatória. */
    public function isNotNull() {
        return $this->notNull;
    }

    /** Marca a coluna como chave primária. */
    public function primaryKey() {
        $this->primaryKey = true;
        return $this;
    }

    /** Indica se a coluna é a chave primária. */
    public function isPrimaryKey() {
        return $this->primaryKey;
    }

    /** Marca a coluna como chave estrangeira. */
    public function foreignKey() {
        $this->foreignKey = true;
        return $this;
    }

    /** Indica se a coluna é chave estrangeira. */
    public function isForeignKey() {
        return $this->foreignKey;
    }

    /** Marca a coluna como auto incremento. */
    public function autoIncrement() {
        $this->autoIncrement = true;
        return $this;
    }

    /** Indica se a coluna é auto incremento. */
    public function isAutoIncrement() {
        return $this->autoIncrement;
    }

    /**
     * Coluna preenchida pelo banco (DEFAULT/ON UPDATE): é lida no select, mas fica fora do insert e do update.
     */
    public function somenteLeitura() {
        $this->somenteLeitura = true;
        return $this;
    }

    /** Indica se a coluna fica fora do insert e do update. */
    public function isSomenteLeitura() {
        return $this->somenteLeitura;
    }

}
