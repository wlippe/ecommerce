<?php

namespace Persistencia;

use Model\ModelIncidente;
use Utils\Query;

/**
 * Persistência dos incidentes de segurança (LGPD). Não há exclusão: o registro é histórico.
 * @author Walter Felipe Bachmann
 * @since 28/11/2026
 */
class PersistenciaIncidente extends PersistenciaPadrao {

    // Ordenações da lista do painel: nome público (query "ordem") => coluna. Só estas valem.
    const ORDENS = [
        "ocorridoEm" => "i.ocorrido_em",
        "descricao" => "i.descricao",
        "anpdEm" => "i.anpd_em",
        "titularesEm" => "i.titulares_em",
        "autor" => "u.nome"
    ];

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelIncidente::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "incidente";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("ocorrido_em", "ocorridoEm")->notNull();
        $this->addColuna("descricao")->notNull();
        $this->addColuna("dados")->notNull();
        $this->addColuna("medidas")->notNull();
        $this->addColuna("anpd_em", "anpdEm");
        $this->addColuna("titulares_em", "titularesEm");
        $this->addColuna("id_usuario", "idUsuario")->foreignKey();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
        // Vem do JOIN com usuario; não existe na tabela.
        $this->addColuna("autor")->somenteLeitura();
    }

    /**
     * O incidente com o nome de quem registrou; null se não existe (confira isErro).
     */
    public function getDetalhe($id) {
        $sql = "SELECT i.*, u.nome AS autor FROM incidente i LEFT JOIN usuario u ON u.id = i.id_usuario WHERE i.id = :id";
        return $this->getModelBySql($sql, [":id" => (int) $id]);
    }

    /**
     * Uma página dos incidentes, do mais recente para o mais antigo (ou na ordem da Pagina), com a busca (descrição, dados
     * afetados, medidas ou autor). Preenche o total da Pagina com um COUNT à parte; [] se nenhum, null se deu erro.
     */
    public function getPagina($pagina) {
        $pagina->setTotal(0);
        $where = "";
        $parametros = [];
        if ($pagina->getBusca() !== null) {
            $where = " WHERE (i.descricao LIKE :busca1 OR i.dados LIKE :busca2 OR i.medidas LIKE :busca3 OR u.nome LIKE :busca4)";
            $termo = $this->getTermoLike($pagina->getBusca());
            $parametros = [":busca1" => $termo, ":busca2" => $termo, ":busca3" => $termo, ":busca4" => $termo];
        }
        $from = " FROM incidente i LEFT JOIN usuario u ON u.id = i.id_usuario";

        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total" . $from . $where, $parametros);
        if ($linha === null) {
            return null;
        }
        $pagina->setTotal($linha["total"]);

        $sql = "SELECT i.*, u.nome AS autor" . $from . $where
            . $this->getSqlOrdem($pagina, self::ORDENS, "i.ocorrido_em DESC, i.id DESC", "i.id DESC")
            . $this->getSqlLimite();
        return $this->getModelsBySql($sql, $parametros + $this->getParametrosLimite($pagina));
    }

}
