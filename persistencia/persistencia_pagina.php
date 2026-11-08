<?php

namespace Persistencia;

use Model\ModelPagina;
use Utils\Query;

/**
 * Persistência das páginas institucionais (lista fixa por slug). A gravação sobe a versão por UPDATE condicional, nunca pelo
 * altera.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class PersistenciaPagina extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelPagina::class;
    }

    public function getTable() {
        return "pagina";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("slug")->notNull();
        $this->addColuna("titulo")->notNull();
        $this->addColuna("conteudo")->notNull();
        $this->addColuna("versao")->notNull();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
    }

    /**
     * Todas as páginas, na ordem em que a lista fixa as define; null se deu erro.
     */
    public function getAllModels() {
        return $this->getModelsBySql("SELECT * FROM pagina ORDER BY FIELD(slug, 'termos', 'privacidade', 'trocas', 'entrega', 'contato'), id");
    }

    /**
     * A página do slug; null se não existe (confira isErro). O slug é conferido pelo chamador contra ModelPagina::SLUGS.
     */
    public function getBySlug($slug) {
        return $this->getModelByColumnValue("slug", $slug);
    }

    /**
     * Grava título e conteúdo e sobe a versão, só se a página ainda estiver na versão lida (edição simultânea não sobrescreve
     * em silêncio). Devolve as linhas encontradas (1 = gravou; 0 = outra pessoa gravou antes) ou null se deu erro.
     */
    public function gravar($pagina, $versaoLida) {
        $query = new Query();
        return $query->executeUpdate(
            "UPDATE pagina SET titulo = :titulo, conteudo = :conteudo, versao = versao + 1 WHERE id = :id AND versao = :versao_lida",
            [
                ":titulo" => $pagina->getTitulo(),
                ":conteudo" => $pagina->getConteudo(),
                ":id" => (int) $pagina->getId(),
                ":versao_lida" => (int) $versaoLida
            ]
        );
    }

}
