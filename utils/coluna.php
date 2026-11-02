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

    public function getNomeBanco() {
        return $this->nomeBanco;
    }

    public function setNomeBanco($nomeBanco) {
        $this->nomeBanco = $nomeBanco;
        return $this;
    }

    public function getNomeModel() {
        return $this->nomeModel;
    }

    public function setNomeModel($nomeModel) {
        $this->nomeModel = $nomeModel;
        return $this;
    }

    public function getTamanho() {
        return $this->tamanho;
    }

    public function setTamanho($tamanho) {
        $this->tamanho = $tamanho;
        return $this;
    }

    public function notNull() {
        $this->notNull = true;
        return $this;
    }

    public function isNotNull() {
        return $this->notNull;
    }

    public function primaryKey() {
        $this->primaryKey = true;
        return $this;
    }

    public function isPrimaryKey() {
        return $this->primaryKey;
    }

    public function foreignKey() {
        $this->foreignKey = true;
        return $this;
    }

    public function isForeignKey() {
        return $this->foreignKey;
    }

    public function autoIncrement() {
        $this->autoIncrement = true;
        return $this;
    }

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

    public function isSomenteLeitura() {
        return $this->somenteLeitura;
    }

}
