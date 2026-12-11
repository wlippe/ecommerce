<?php

namespace Persistencia;

use Model\ModelCupom;
use Model\ModelResgate;
use Utils\Query;

/**
 * Persistência dos cupons (E52). usos (resgates ativos) é coluna só leitura, preenchida pela consulta da lista do painel.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class PersistenciaCupom extends PersistenciaPadrao {

    // Ordenações da lista do painel: nome público (query "ordem") => coluna. Só estas valem.
    const ORDENS = [
        "codigo" => "c.codigo",
        "tipo" => "c.tipo",
        "valor" => "c.valor",
        "inicio" => "c.inicio",
        "fim" => "c.fim",
        "usos" => "usos",
        "ativo" => "c.ativo",
        "atualizadoEm" => "c.atualizado_em"
    ];

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelCupom::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "cupom";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("codigo")->notNull();
        $this->addColuna("tipo")->notNull();
        $this->addColuna("valor")->notNull();
        $this->addColuna("minimo")->notNull();
        $this->addColuna("inicio");
        $this->addColuna("fim");
        $this->addColuna("limite_total", "limiteTotal");
        $this->addColuna("limite_cliente", "limiteCliente");
        $this->addColuna("primeira_compra", "primeiraCompra")->notNull();
        $this->addColuna("acumula")->notNull();
        $this->addColuna("ativo")->notNull();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
        // Vem da subconsulta da lista; não existe na tabela.
        $this->addColuna("usos")->somenteLeitura();
    }

    /**
     * O cupom pelo código já normalizado; null se não existe (confira isErro).
     */
    public function getByCodigo($codigo) {
        return $this->getModelBySql("SELECT * FROM cupom WHERE codigo = :codigo", [":codigo" => (string) $codigo]);
    }

    /**
     * Trava o cupom até o fim da transação (SELECT ... FOR UPDATE) e o devolve como está agora; null se não existe (confira
     * isErro). Na criação do pedido vem depois das variações: quem grava um resgate sempre trava o cupom antes.
     */
    public function bloquear($id) {
        return $this->getModelBySql("SELECT * FROM cupom WHERE id = :id FOR UPDATE", [":id" => (int) $id]);
    }

    /**
     * Uma página dos cupons com os usos (resgates ativos), do mais recente para o mais antigo (ou na ordem da Pagina), com a
     * busca no código. Preenche o total da Pagina com um COUNT à parte; [] se nenhum, null se deu erro.
     */
    public function getPagina($pagina) {
        $pagina->setTotal(0);
        $where = "";
        $parametros = [];
        if ($pagina->getBusca() !== null) {
            $where = " WHERE c.codigo LIKE :busca";
            $parametros = [":busca" => $this->getTermoLike(strtoupper($pagina->getBusca()))];
        }
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM cupom c" . $where, $parametros);
        if ($linha === null) {
            return null;
        }
        $pagina->setTotal($linha["total"]);

        $sql = "SELECT c.*, (SELECT COUNT(*) FROM resgate r WHERE r.id_cupom = c.id AND r.situacao = " . ModelResgate::SITUACAO_ATIVO . ") AS usos"
            . " FROM cupom c" . $where
            . $this->getSqlOrdem($pagina, self::ORDENS, "c.id DESC", "c.id DESC")
            . $this->getSqlLimite();
        return $this->getModelsBySql($sql, $parametros + $this->getParametrosLimite($pagina));
    }

}
