<?php

namespace Controller;

use Persistencia\PersistenciaAvaliacao;
use Persistencia\PersistenciaPagina;
use Persistencia\PersistenciaPergunta;
use Persistencia\PersistenciaProduto;
use Utils\Seo;

/**
 * API pública da vitrine (catálogo): só produtos publicados.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ControllerHome extends ControllerPadrao {

    /**
     * GET: produtos publicados com cores (estoque por tamanho) e imagens.
     */
    public function produtos() {
        $persistencia = new PersistenciaProduto();
        $produtos = $persistencia->carregarRelacionamentos($persistencia->getPublicados());
        if ($produtos === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($produtos);
    }

    /**
     * GET ?id=N: um produto publicado no mesmo formato da lista (página do produto); rascunho, arquivado, inexistente ou id inválido = 404.
     */
    public function produto() {
        $id = $this->getQueryInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado();
            return;
        }
        $persistencia = new PersistenciaProduto();
        $produto = $persistencia->getPublicadoPorId($id);
        if ($produto === null) {
            if ($persistencia->isErro()) {
                $this->responderErroInterno();
                return;
            }
            $this->responderNaoEncontrado();
            return;
        }
        $produtos = $persistencia->carregarRelacionamentos([$produto]);
        if ($produtos === null) {
            $this->responderErroInterno();
            return;
        }
        $produtos[0]->setComGuia(true);
        // E54: média e total das avaliações aprovadas (para tirar a avaliação, apague este bloco).
        $persistenciaAvaliacao = new PersistenciaAvaliacao();
        if ($persistenciaAvaliacao->carregarResumo($produtos) === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($produtos[0]);
    }

    /**
     * GET /sitemap.xml: home, produtos publicados (lastmod = atualizado_em), páginas institucionais visíveis e /perguntas se houver ativa.
     */
    public function sitemap() {
        $persistenciaProduto = new PersistenciaProduto();
        $produtos = $persistenciaProduto->getPublicados();
        $persistenciaPagina = new PersistenciaPagina();
        $slugs = $persistenciaPagina->getSlugsAtivos();
        $persistenciaPergunta = new PersistenciaPergunta();
        $perguntas = $persistenciaPergunta->getAtivas();
        if ($produtos === null || $slugs === null || $perguntas === null) {
            $this->responderErroInterno();
            return;
        }
        $entradas = [Seo::urlSitemap("/")];
        foreach ($produtos as $produto) {
            $entradas[] = Seo::urlSitemap($produto->getCaminho(), $produto->getAtualizadoEm());
        }
        foreach ($slugs as $slug) {
            $entradas[] = Seo::urlSitemap("/" . $slug);
        }
        if (count($perguntas) > 0) {
            $entradas[] = Seo::urlSitemap("/perguntas");
        }
        $this->enviarTexto("application/xml; charset=utf-8", Seo::montarSitemap($entradas));
    }

    /**
     * GET /robots.txt: bloqueia as áreas privadas e aponta o sitemap.
     */
    public function robots() {
        $this->enviarTexto("text/plain; charset=utf-8", Seo::montarRobots());
    }

    /**
     * Envia o texto puro com o tipo informado (não é JSON), descartando a saída pendente do buffer.
     */
    private function enviarTexto($tipo, $corpo) {
        if (ob_get_level() > 0) {
            ob_clean();
        }
        if (!headers_sent()) {
            http_response_code(200);
            header("Content-Type: " . $tipo);
            header("Content-Length: " . strlen($corpo));
            header("Cache-Control: public, max-age=3600");
        }
        echo $corpo;
    }

}
