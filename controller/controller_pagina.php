<?php

namespace Controller;

use Model\ModelPagina;
use Persistencia\PersistenciaPagina;
use Utils\HttpStatus;
use Utils\Validate;

/**
 * API das páginas institucionais: leitura pública (uma por slug da lista fixa, ou todas) e edição do texto pelo administrador.
 * O conteúdo é sempre texto puro: nunca é interpretado como HTML.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ControllerPagina extends ControllerPadrao {

    const MENSAGEM_NAO_ENCONTRADA = "Página não encontrada.";
    const MENSAGEM_MUDOU = "A página foi alterada por outra pessoa. Feche, abra de novo e repita a edição.";

    /**
     * GET ?slug=: a página do slug (404 se não é da lista fixa, está desativada ou o liga/desliga geral está desligado). Sem slug, as
     * páginas visíveis, na ordem da lista.
     */
    public function obter() {
        $persistencia = new PersistenciaPagina();
        $slug = $this->getQueryTexto("slug");
        if ($slug === null) {
            $paginas = $persistencia->getAtivas();
            if ($paginas === null) {
                $this->responderErroInterno();
                return;
            }
            $this->responderSucesso($paginas);
            return;
        }
        if (!ModelPagina::isSlugValido($slug)) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        $slugsAtivos = $persistencia->getSlugsAtivos();
        if ($slugsAtivos === null) {
            $this->responderErroInterno();
            return;
        }
        if (!in_array($slug, $slugsAtivos, true)) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        $pagina = $persistencia->getBySlug($slug);
        if ($pagina === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($pagina === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        $this->responderSucesso($pagina);
    }

    /**
     * Painel, GET: todas as páginas, ligadas ou não, na ordem da lista fixa.
     */
    public function listar() {
        $persistencia = new PersistenciaPagina();
        $paginas = $persistencia->getAllModels();
        if ($paginas === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($paginas);
    }

    /**
     * POST (id, ativo: sim/não): liga ou desliga a página aberta na linha (nunca cria); texto e versão não mudam.
     */
    public function ativar() {
        $id = $this->getInteiro("id");
        $ativo = $this->getBooleano("ativo");
        $validate = new Validate();
        $validate->required("id", $id);
        if ($ativo === null) {
            $validate->addError("ativo", "Valor inválido.");
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaPagina();
        $pagina = $persistencia->getById($id);
        if ($pagina === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($pagina === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        if ($persistencia->alterarAtivo($id, $ativo) === null) {
            $this->responderErroInterno();
            return;
        }
        $atual = $persistencia->getById($id);
        if ($atual === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($atual);
    }

    /**
     * POST (id, titulo, conteudo, versao): edita a página aberta pelo lápis (nunca cria) e sobe a versão. A versao enviada é a
     * que a tela leu; se a página já mudou, responde 409. Quebras de linha viram LF.
     */
    public function salvar() {
        $id = $this->getInteiro("id");
        $titulo = $this->getTexto("titulo");
        $conteudo = $this->getTexto("conteudo");
        $versao = $this->getInteiro("versao");
        if ($conteudo !== null) {
            $conteudo = str_replace(["\r\n", "\r"], "\n", $conteudo);
        }

        $validate = new Validate();
        $validate->required("id", $id);
        $validate->required("titulo", $titulo)->max("titulo", $titulo, ModelPagina::TAMANHO_TITULO);
        $validate->required("conteudo", $conteudo)->max("conteudo", $conteudo, ModelPagina::TAMANHO_CONTEUDO);
        $validate->required("versao", $versao);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaPagina();
        $pagina = $persistencia->getById($id);
        if ($pagina === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($pagina === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        $pagina->setTitulo($titulo);
        $pagina->setConteudo($conteudo);

        $linhas = $persistencia->gravar($pagina, $versao);
        if ($linhas === null) {
            $this->responderErroInterno();
            return;
        }
        if ($linhas === 0) {
            $this->responderErro(self::MENSAGEM_MUDOU, HttpStatus::CONFLICT);
            return;
        }
        $atual = $persistencia->getById($id);
        if ($atual === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($atual);
    }

}
