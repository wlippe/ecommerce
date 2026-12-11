<?php

namespace Controller;

use Model\ModelFavorito;
use Persistencia\PersistenciaFavorito;
use Persistencia\PersistenciaProduto;
use Utils\Validate;

/**
 * API dos favoritos do cliente logado (E51; funcionalidade isolada: para desligar, tire as rotas de /api/favoritos): ids dos
 * favoritos (para o coração dos cards), os produtos publicados favoritados (a tela /conta/favoritos), adicionar e remover,
 * ambos idempotentes. Até 200 por cliente. Rascunho e arquivado continuam gravados, mas somem da lista de produtos. Não é auditado.
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class ControllerFavorito extends ControllerPadrao {

    const MENSAGEM_PRODUTO = "Produto não encontrado.";
    const MENSAGEM_LIMITE = "Você já tem 200 favoritos. Remova algum para adicionar outro.";

    /**
     * GET: os favoritos do cliente (id, idProduto, criadoEm), só para marcar o coração; leve, sem os produtos.
     */
    public function listar() {
        $persistencia = new PersistenciaFavorito();
        $favoritos = $persistencia->getByUsuario($this->getIdUsuarioLogado());
        if ($favoritos === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($favoritos);
    }

    /**
     * GET: os produtos favoritados que continuam publicados, do favorito mais novo ao mais antigo, no formato do catálogo.
     */
    public function produtos() {
        $persistencia = new PersistenciaProduto();
        $produtos = $persistencia->carregarRelacionamentos($persistencia->getFavoritos($this->getIdUsuarioLogado()));
        if ($produtos === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($produtos);
    }

    /**
     * POST: id_produto. Só produto publicado (senão 404). Repetir não duplica nem dá erro (204); o 201º favorito é 422 em `favorito`.
     */
    public function adicionar() {
        $idProduto = $this->getInteiro("id_produto");
        if ($idProduto === null || $idProduto < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_PRODUTO);
            return;
        }
        $persistenciaProduto = new PersistenciaProduto();
        $produto = $persistenciaProduto->getPublicadoPorId($idProduto);
        if ($produto === null) {
            if ($persistenciaProduto->isErro()) {
                $this->responderErroInterno();
                return;
            }
            $this->responderNaoEncontrado(self::MENSAGEM_PRODUTO);
            return;
        }

        $idUsuario = $this->getIdUsuarioLogado();
        $persistencia = new PersistenciaFavorito();
        $limite = false;
        $gravou = $this->emTransacao(function () use ($persistencia, $idUsuario, $idProduto, &$limite) {
            if (!$persistencia->bloquearUsuario($idUsuario)) {
                return false;
            }
            $favorito = $persistencia->isFavorito($idUsuario, $idProduto);
            if ($favorito === null) {
                return false;
            }
            if ($favorito) {
                return true;
            }
            $total = $persistencia->contarPorUsuario($idUsuario);
            if ($total === null) {
                return false;
            }
            if ($total >= ModelFavorito::LIMITE_POR_CLIENTE) {
                $limite = true;
                return false;
            }
            return $persistencia->adicionar($idUsuario, $idProduto);
        });

        if ($limite) {
            $validate = new Validate();
            $validate->addError("favorito", self::MENSAGEM_LIMITE);
            $this->responderErroValidacao($validate);
            return;
        }
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSemConteudo();
    }

    /**
     * POST: id_produto. Tira o produto dos favoritos; repetir (ou produto que não era favorito) também responde 204.
     */
    public function remover() {
        $idProduto = $this->getInteiro("id_produto");
        if ($idProduto === null || $idProduto < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_PRODUTO);
            return;
        }
        $persistencia = new PersistenciaFavorito();
        if (!$persistencia->remover($this->getIdUsuarioLogado(), $idProduto)) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSemConteudo();
    }

}
