<?php

namespace Controller;

use Exception;
use Model\ModelProduto;
use Model\ModelProdutoImagem;
use Model\ModelProdutoVariacao;
use Persistencia\PersistenciaCategoria;
use Persistencia\PersistenciaCor;
use Persistencia\PersistenciaModelo;
use Persistencia\PersistenciaProduto;
use Persistencia\PersistenciaProdutoImagem;
use Persistencia\PersistenciaProdutoVariacao;
use Persistencia\PersistenciaTamanho;
use Utils\Conexao;
use Utils\HttpStatus;
use Utils\Log;
use Utils\Sanitizacao;
use Utils\Upload;
use Utils\Validate;

use const DIR_ROOT;

/**
 * API de produtos do painel: listar, cadastrar (com variações e imagens numa transação),
 * alterar dados básicos e remover.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ControllerProduto extends ControllerPadrao {

    const TAMANHO_NOME = 100;
    const TAMANHO_SKU = 30;
    const TAMANHO_DESCRICAO = 2000;
    const PRECO_MAXIMO = 99999999.99;
    const LIMITE_IMAGENS = 10;
    const MENSAGEM_ERRO_SALVAR = "Não foi possível salvar o produto. Tente novamente.";

    /**
     * GET: todos os produtos com categoria, variações e imagens.
     */
    public function listar() {
        $persistencia = new PersistenciaProduto();
        $this->responderSucesso($persistencia->carregarRelacionamentos($persistencia->getAllModels()));
    }

    /**
     * POST multipart: dados do produto, estoque[cor][tamanho] = quantidade e imagens[] (a primeira é a capa).
     */
    public function cadastrar() {
        $validate = new Validate();
        $produto = $this->lerProduto($validate);
        $this->aplicarCategoriaModelo($produto, $validate);
        $this->validarRegras($produto, $validate);
        $variacoes = $this->lerVariacoes($validate);
        $imagens = $this->getRequest()->getArquivos("imagens");
        $this->validarImagens($imagens, $validate);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        if (!$this->gravarProdutoCompleto($produto, $variacoes, $imagens)) {
            $this->responderErro(self::MENSAGEM_ERRO_SALVAR, HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }
        $this->responderCriado($this->carregarProduto($produto->getId()));
    }

    /**
     * POST: altera os dados básicos do produto informado em id (variações e imagens não mudam aqui).
     */
    public function alterar() {
        $validate = new Validate();
        $id = $this->getInteiro("id");
        $validate->required("id", $id);
        $produto = $this->lerProduto($validate);
        $produto->setId($id);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaProduto();
        if ($persistencia->getById($id) === null) {
            $this->responderNaoEncontrado("Produto não encontrado.");
            return;
        }

        $this->aplicarCategoriaModelo($produto, $validate);
        $this->validarRegras($produto, $validate);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }
        if (!$persistencia->altera($produto)) {
            $this->responderErro(self::MENSAGEM_ERRO_SALVAR, HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }
        $this->responderSucesso($this->carregarProduto($id));
    }

    /**
     * POST: remove o produto informado em id; o banco apaga variações, imagens e histórico, e aqui saem os arquivos.
     */
    public function remover() {
        $id = $this->getInteiro("id");
        if ($id === null) {
            $validate = new Validate();
            $validate->addError("id", "Informe o produto a remover.");
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaProduto();
        $produto = $persistencia->getById($id);
        if ($produto === null) {
            $this->responderNaoEncontrado("Produto não encontrado.");
            return;
        }

        $persistenciaImagem = new PersistenciaProdutoImagem();
        $imagens = $persistenciaImagem->getByProduto($id);
        if (!$persistencia->delete($produto)) {
            $this->responderErro("Não foi possível remover o produto. Tente novamente.", HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }

        foreach ($imagens as $imagem) {
            Upload::remover($this->getDiretorioImagens(), $imagem->getArquivo());
        }
        $this->responderSemConteudo();
    }

    /**
     * Lê e valida os campos do formulário "Cadastrar produto" e devolve o model preenchido.
     */
    private function lerProduto($validate) {
        $nome = $this->getTexto("nome");
        $sku = $this->getTexto("sku");
        $preco = $this->getDecimal("preco");
        $precoPromocional = $this->getDecimal("preco_promocional");
        $descricao = $this->getTexto("descricao");
        $statusTexto = $this->getTexto("status");
        $status = ModelProduto::STATUS_PUBLICADO;
        if ($statusTexto !== null) {
            $status = ModelProduto::getStatusPorTexto($statusTexto);
        }

        $validate->required("nome", $nome)->max("nome", $nome, self::TAMANHO_NOME);
        $validate->max("sku", $sku, self::TAMANHO_SKU);
        $validate->required("preco", $preco)->minValor("preco", $preco, 0)->maxValor("preco", $preco, self::PRECO_MAXIMO);
        $validate->minValor("preco_promocional", $precoPromocional, 0)->maxValor("preco_promocional", $precoPromocional, self::PRECO_MAXIMO);
        $validate->max("descricao", $descricao, self::TAMANHO_DESCRICAO);
        if ($status === null) {
            $validate->addError("status", "Selecione Publicado ou Rascunho.");
        }

        $produto = new ModelProduto();
        $produto->setNome($nome);
        $produto->setSku($sku);
        $produto->setPreco($preco);
        $produto->setPrecoPromocional($precoPromocional);
        $produto->setDescricao($descricao);
        $produto->setStatus($status);
        return $produto;
    }

    /**
     * Troca os nomes de categoria e modelagem vindos da tela pelos ids; nome vazio deixa sem.
     */
    private function aplicarCategoriaModelo($produto, $validate) {
        $nomeCategoria = $this->getTexto("categoria");
        if ($nomeCategoria !== null) {
            $persistencia = new PersistenciaCategoria();
            $categoria = $persistencia->getByNome($nomeCategoria);
            if ($categoria === null) {
                $validate->addError("categoria", "Selecione uma categoria cadastrada.");
            } else {
                $produto->setIdCategoria($categoria->getId());
            }
        }

        $nomeModelo = $this->getTexto("modelo");
        if ($nomeModelo !== null) {
            $persistencia = new PersistenciaModelo();
            $modelo = $persistencia->getByNome($nomeModelo);
            if ($modelo === null) {
                $validate->addError("modelo", "Selecione uma modelagem cadastrada.");
            } else {
                $produto->setIdModelo($modelo->getId());
            }
        }
    }

    /**
     * SKU único e preço promocional menor que o preço normal.
     */
    private function validarRegras($produto, $validate) {
        if ($produto->getSku() !== null) {
            $persistencia = new PersistenciaProduto();
            $existente = $persistencia->getBySku($produto->getSku());
            if ($existente !== null && (int) $existente->getId() !== (int) $produto->getId()) {
                $validate->addError("sku", "Já existe um produto com este SKU.");
            }
        }

        $preco = $produto->getPreco();
        $promocional = $produto->getPrecoPromocional();
        if ($preco !== null && $promocional !== null && (float) $promocional >= (float) $preco) {
            $validate->addError("preco_promocional", "O preço promocional deve ser menor que o preço normal.");
        }
    }

    /**
     * Converte estoque[cor][tamanho] = quantidade (formulário ou JSON) em variações, validando nomes e quantidades.
     */
    private function lerVariacoes($validate) {
        $variacoes = [];
        $estoque = $this->toMapa($this->getRequest()->getParametro("estoque"));
        if ($estoque === null) {
            return $variacoes;
        }

        $persistenciaCor = new PersistenciaCor();
        $persistenciaTamanho = new PersistenciaTamanho();
        foreach ($estoque as $nomeCor => $quantidades) {
            $cor = $persistenciaCor->getByNome(Sanitizacao::texto($nomeCor));
            $mapaTamanhos = $this->toMapa($quantidades);
            if ($cor === null || $mapaTamanhos === null) {
                $validate->addError("estoque", "Uma das cores selecionadas não está cadastrada.");
                return [];
            }

            foreach ($mapaTamanhos as $nomeTamanho => $valor) {
                $tamanho = $persistenciaTamanho->getByNome(Sanitizacao::texto($nomeTamanho));
                if ($tamanho === null) {
                    $validate->addError("estoque", "Um dos tamanhos selecionados não está cadastrado.");
                    return [];
                }

                $quantidade = Sanitizacao::inteiro($valor);
                if ($quantidade === null || $quantidade < 0) {
                    $validate->addError("estoque", "Informe uma quantidade inteira, zero ou maior, para " . $cor->getNome() . " · " . $tamanho->getNome() . ".");
                    return [];
                }

                $variacao = new ModelProdutoVariacao();
                $variacao->setIdCor($cor->getId());
                $variacao->setIdTamanho($tamanho->getId());
                $variacao->setQuantidade($quantidade);
                $variacoes[] = $variacao;
            }
        }
        return $variacoes;
    }

    private function validarImagens($imagens, $validate) {
        if (count($imagens) > self::LIMITE_IMAGENS) {
            $validate->addError("imagens", "Envie no máximo " . self::LIMITE_IMAGENS . " imagens.");
            return;
        }
        foreach ($imagens as $arquivo) {
            Upload::validarImagem($arquivo, $validate, "imagens");
        }
    }

    /**
     * Grava produto, variações e imagens numa transação. Se algo falhar, desfaz o banco e apaga os arquivos gravados.
     */
    private function gravarProdutoCompleto($produto, $variacoes, $imagens) {
        if (!Conexao::iniciarTransacao()) {
            return false;
        }

        $gravadas = [];
        try {
            $persistenciaProduto = new PersistenciaProduto();
            $persistenciaVariacao = new PersistenciaProdutoVariacao();
            $persistenciaImagem = new PersistenciaProdutoImagem();
            $sucesso = $persistenciaProduto->insere($produto) !== null;

            foreach ($variacoes as $variacao) {
                if ($sucesso) {
                    $variacao->setIdProduto($produto->getId());
                    $sucesso = $persistenciaVariacao->insere($variacao) !== null;
                }
            }

            foreach ($imagens as $ordem => $arquivo) {
                if ($sucesso) {
                    $nome = Upload::salvarImagem($arquivo, $this->getDiretorioImagens());
                    $sucesso = $nome !== null;
                }
                if ($sucesso) {
                    $gravadas[] = $nome;
                    $imagem = new ModelProdutoImagem();
                    $imagem->setIdProduto($produto->getId());
                    $imagem->setArquivo($nome);
                    $imagem->setOrdem($ordem);
                    $sucesso = $persistenciaImagem->insere($imagem) !== null;
                }
            }

            if ($sucesso && Conexao::confirmarTransacao()) {
                return true;
            }
        } catch (Exception $ex) {
            Log::erro("Erro ao cadastrar produto", $ex);
        }

        Conexao::desfazerTransacao();
        foreach ($gravadas as $nome) {
            Upload::remover($this->getDiretorioImagens(), $nome);
        }
        return false;
    }

    /**
     * Busca o produto pelo id já com categoria, variações e imagens.
     */
    private function carregarProduto($id) {
        $persistencia = new PersistenciaProduto();
        $produto = $persistencia->getById($id);
        $persistencia->carregarRelacionamentos([$produto]);
        return $produto;
    }

    /**
     * Mapa vindo do formulário (array) ou do JSON (stdClass); null se não for nenhum dos dois.
     */
    private function toMapa($valor) {
        if (is_array($valor)) {
            return $valor;
        }
        if (is_object($valor)) {
            return get_object_vars($valor);
        }
        return null;
    }

    private function getDiretorioImagens() {
        return DIR_ROOT . ModelProdutoImagem::PASTA;
    }

}
