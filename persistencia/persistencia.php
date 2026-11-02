<?php

namespace App\Persistencia;

/**
 * Interface de persistencia de dados no banco.
 * @author Walter Felipe Bachmann
 */
interface Persistencia {

    /**
     * Método que retorna o nome do modelo automaticamente de acordo com o nome da persistencia.
     */
    public function getModelClass();

    /**
     * Retorna a tabela do banco de dados.
     */
    public function getTable();

    /**
     * Retorna os relacionamentos "colunas" da tabela.
     */
    public function setRelacionamento();

}
