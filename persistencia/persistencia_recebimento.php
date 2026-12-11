<?php

namespace Persistencia;

use Model\ModelFuncionalidade;
use Model\ModelRecebimento;
use Utils\MercadoPago;

/**
 * Persistência dos meios de pagamento do checkout.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class PersistenciaRecebimento extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelRecebimento::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "recebimento";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("tipo")->notNull();
        $this->addColuna("nome")->notNull();
        $this->addColuna("instrucoes");
        $this->addColuna("ordem")->notNull();
        $this->addColuna("ativo")->notNull();
        $this->addColuna("id_conta", "idConta")->foreignKey();
        $this->addColuna("expiracao")->notNull();
        $this->addColuna("desconto")->notNull();
        $this->addColuna("parcelas")->notNull();
        $this->addColuna("parcela_minima", "parcelaMinima")->notNull();
    }

    /**
     * Todos (painel), pela ordem de exibição; null se deu erro.
     */
    public function getAllModels() {
        return $this->getModelsBySql("SELECT * FROM recebimento ORDER BY ordem, nome, id");
    }

    /**
     * Os que podem ser escolhidos no checkout: ativos e, no PIX manual, com a conta ativa; null se deu erro.
     */
    public function getDisponiveis() {
        $sql = "SELECT r.* FROM recebimento r LEFT JOIN conta c ON c.id = r.id_conta "
            . "WHERE r.ativo = 1 AND (r.tipo <> :pix OR c.ativo = 1) ORDER BY r.ordem, r.nome, r.id";
        return $this->getModelsBySql($sql, [":pix" => ModelRecebimento::TIPO_PIX_MANUAL]);
    }

    /**
     * O meio de cartão ativo (E25; o de menor ordem, se houver mais de um) e só com o Mercado Pago configurado para cartão:
     * decide se a view do checkout carrega o SDK e se a página do produto mostra o parcelamento. null se não há (ou deu erro).
     */
    public function getCartaoDisponivel() {
        $funcionalidade = new PersistenciaFuncionalidade();
        if (!MercadoPago::isCartaoConfigurado() || !$funcionalidade->isAtiva(ModelFuncionalidade::CHAVE_CARTAO)) {
            return null;
        }
        $sql = "SELECT * FROM recebimento WHERE tipo = :tipo AND ativo = 1 ORDER BY ordem, nome, id LIMIT 1";
        return $this->getModelBySql($sql, [":tipo" => ModelRecebimento::TIPO_CARTAO]);
    }

}
