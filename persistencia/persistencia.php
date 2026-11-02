<?php

namespace Persistencia;

/**
 * Contrato das persistências de dados do banco.
 * @author Walter Felipe Bachmann
 */
interface Persistencia {

    /**
     * Retorna a classe do modelo que a persistência manipula.
     */
    public function getModelClass();

    /**
     * Retorna o nome da tabela no banco de dados.
     */
    public function getTable();

    /**
     * Mapeia as colunas da tabela com as propriedades do modelo.
     */
    public function setRelacionamento();

    /**
     * Busca o modelo pela chave primária, ou null.
     */
    public function getById($id);

    /**
     * Insere o modelo no banco e devolve o próprio modelo com a chave gerada.
     */
    public function insere($model);

    /**
     * Altera o registro do modelo, identificado pela chave primária.
     */
    public function altera($model);

    /**
     * Remove o registro do modelo, identificado pela chave primária.
     */
    public function delete($model);

}
