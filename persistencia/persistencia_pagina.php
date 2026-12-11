<?php

namespace Persistencia;

use Model\ModelFuncionalidade;
use Model\ModelPagina;
use Utils\Query;

/**
 * Persistência das páginas institucionais (lista fixa por slug). A gravação sobe a versão por UPDATE condicional, nunca pelo
 * altera.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class PersistenciaPagina extends PersistenciaPadrao {

    const SQL_GERAL_LIGADO = "COALESCE((SELECT paginas FROM loja ORDER BY id LIMIT 1), 1) = 1";

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelPagina::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "pagina";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("slug")->notNull();
        $this->addColuna("titulo")->notNull();
        $this->addColuna("conteudo")->notNull();
        $this->addColuna("versao")->notNull();
        $this->addColuna("ativo")->notNull();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
    }

    /**
     * Todas as páginas, na ordem em que a lista fixa as define; null se deu erro.
     */
    public function getAllModels() {
        return $this->getModelsBySql("SELECT * FROM pagina ORDER BY FIELD(slug, 'termos', 'privacidade', 'trocas', 'entrega', 'contato'), id");
    }

    /**
     * Páginas visíveis ao público, na ordem da lista fixa: só as ligadas, e nenhuma se o liga/desliga geral da loja está desligado
     * (sem registro de loja vale ligado); null se deu erro.
     */
    public function getAtivas() {
        // F03: com a funcionalidade "paginas" desligada nenhuma página é pública (o liga/desliga da loja segue valendo também).
        $funcionalidade = new PersistenciaFuncionalidade();
        if (!$funcionalidade->isAtiva(ModelFuncionalidade::CHAVE_PAGINAS)) {
            return [];
        }
        return $this->getModelsBySql("SELECT * FROM pagina WHERE ativo = 1 AND " . self::SQL_GERAL_LIGADO
            . " ORDER BY FIELD(slug, 'termos', 'privacidade', 'trocas', 'entrega', 'contato'), id");
    }

    /**
     * Slugs das páginas visíveis ao público (mesma regra de getAtivas); null se deu erro.
     */
    public function getSlugsAtivos() {
        $paginas = $this->getAtivas();
        if ($paginas === null) {
            return null;
        }
        $slugs = [];
        foreach ($paginas as $pagina) {
            $slugs[] = $pagina->getSlug();
        }
        return $slugs;
    }

    /**
     * Liga ou desliga uma página (só a coluna ativo; texto e versão não mudam). Devolve as linhas encontradas (0 = id inexistente)
     * ou null se deu erro.
     */
    public function alterarAtivo($id, $ativo) {
        $query = new Query();
        return $query->executeUpdate("UPDATE pagina SET ativo = :ativo WHERE id = :id", [":ativo" => (int) $ativo, ":id" => (int) $id]);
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
