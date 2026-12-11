<?php

namespace Controller;

use Model\ModelAuditoria;
use Model\ModelFuncionalidade;
use Model\ModelGrade;
use Model\ModelImagem;
use Model\ModelProduto;
use Persistencia\PersistenciaFuncionalidade;
use Persistencia\PersistenciaGrade;
use Persistencia\PersistenciaImagem;
use Persistencia\PersistenciaItem;
use Persistencia\PersistenciaCategoria;
use Persistencia\PersistenciaModelagem;
use Persistencia\PersistenciaProduto;
use Persistencia\PersistenciaReserva;
use Persistencia\PersistenciaTamanho;
use Persistencia\PersistenciaVariacao;
use Throwable;
use Utils\Conexao;
use Utils\HttpStatus;
use Utils\Log;
use Utils\Upload;
use Utils\Validate;

/**
 * API de produtos do painel: listar, cadastrar e alterar (com imagens e grade de tamanhos numa transação) e remover.
 * O estoque não entra aqui: é lançado por movimentação no ControllerEstoque, que cria as variações.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ControllerProduto extends ControllerPadrao {

    const TAMANHO_NOME = 100;
    const TAMANHO_SKU = 30;
    const TAMANHO_DESCRICAO = 2000;
    const PRECO_MAXIMO = 99999999.99;
    const LIMITE_IMAGENS = 10;
    const NOVA_IMAGEM = "nova";
    const MENSAGEM_ERRO_SALVAR = "Não foi possível salvar o produto. Tente novamente.";
    const MENSAGEM_SKU_DUPLICADO = "Já existe um produto com este SKU.";
    const MENSAGEM_VENDIDO = "Este produto já foi vendido. Arquive-o para tirá-lo da loja.";
    const REMOCAO_ERRO = 0;
    const REMOCAO_FEITA = 1;
    const REMOCAO_VENDIDO = 2;

    /**
     * GET: todos os produtos com modelagem, variações e imagens.
     */
    public function listar() {
        $persistencia = new PersistenciaProduto();
        $produtos = $persistencia->carregarRelacionamentos($persistencia->getAllModels());
        if ($produtos === null) {
            $this->responderErroInterno();
            return;
        }
        // O custo só sai no painel.
        foreach ($produtos as $produto) {
            $produto->setComCusto(true);
        }
        $this->responderSucesso($produtos);
    }

    /**
     * POST multipart: dados do produto, tamanhos[] (nomes da grade) e imagens[] (a primeira é a capa).
     */
    public function cadastrar() {
        $validate = new Validate();
        $produto = $this->lerProduto($validate);
        $tamanhos = $this->lerGrade($validate);
        if ($tamanhos === null || !$this->aplicarModelagem($produto, $validate) || !$this->aplicarCategoria($produto, $validate, null) || !$this->validarRegras($produto, $validate)) {
            $this->responderErroInterno();
            return;
        }
        $produto->setTamanhos($tamanhos);
        $imagens = $this->getRequest()->getArquivos("imagens");
        $this->validarImagens($imagens, $validate);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        if (!$this->gravarProdutoComImagens($produto, $imagens, $validate)) {
            if (!$validate->check()) {
                $this->responderErroValidacao($validate);
                return;
            }
            $this->responderErro(self::MENSAGEM_ERRO_SALVAR, HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }
        $cadastrado = $this->carregarProduto($produto->getId());
        if ($cadastrado === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderCriado($cadastrado);
    }

    /**
     * POST multipart: altera o produto de id; com imagens_editadas=1, ordem_imagens[] é a galeria final (atual pelo nome ou "nova"; a primeira é a capa).
     * A grade (tamanhos[]) é sincronizada, tamanho com estoque não sai e as variações não mudam aqui.
     */
    public function alterar() {
        $validate = new Validate();
        $id = $this->getInteiro("id");
        $validate->required("id", $id);
        $produto = $this->lerProduto($validate);
        $produto->setId($id);
        $tamanhos = $this->lerGrade($validate);
        if ($tamanhos === null) {
            $this->responderErroInterno();
            return;
        }
        $produto->setTamanhos($tamanhos);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaProduto();
        $atual = $persistencia->getById($id);
        if ($atual === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($atual === null) {
            $this->responderNaoEncontrado("Produto não encontrado.");
            return;
        }

        if (!$this->aplicarModelagem($produto, $validate) || !$this->aplicarCategoria($produto, $validate, $atual->getIdCategoria()) || !$this->validarRegras($produto, $validate)) {
            $this->responderErroInterno();
            return;
        }

        $editarImagens = $this->getBooleano("imagens_editadas") === true;
        $ordem = $this->getListaTexto("ordem_imagens");
        $novas = $this->getRequest()->getArquivos("imagens");
        $atuais = [];
        if ($editarImagens) {
            $atuais = $this->getMapaImagens($id);
            if ($atuais === null) {
                $this->responderErroInterno();
                return;
            }
            $this->validarOrdemImagens($ordem, $novas, $atuais, $validate);
            $this->validarImagens($novas, $validate);
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        if (!$this->gravarAlteracao($atual, $produto, $editarImagens, $ordem, $novas, $atuais, $validate)) {
            if (!$validate->check()) {
                $this->responderErroValidacao($validate);
                return;
            }
            $this->responderErro(self::MENSAGEM_ERRO_SALVAR, HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }
        $produto = $this->carregarProduto($id);
        if ($produto === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($produto);
    }

    /**
     * POST: remove o produto informado em id; o banco apaga variações, imagens e histórico, e aqui saem os arquivos.
     * Produto com item de pedido ou reserva não sai (409): o painel arquiva em vez de excluir.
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
        if ($produto === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($produto === null) {
            $this->responderNaoEncontrado("Produto não encontrado.");
            return;
        }

        $persistenciaImagem = new PersistenciaImagem();
        $imagens = $persistenciaImagem->getByProduto($id);
        if ($imagens === null) {
            $this->responderErroInterno();
            return;
        }
        $resultado = $this->apagarSemVenda($produto);
        if ($resultado === self::REMOCAO_VENDIDO) {
            $this->responderErro(self::MENSAGEM_VENDIDO, HttpStatus::CONFLICT);
            return;
        }
        if ($resultado !== self::REMOCAO_FEITA) {
            $this->responderErro("Não foi possível remover o produto. Tente novamente.", HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }

        foreach ($imagens as $imagem) {
            Upload::remover($this->getDiretorioImagens(), $imagem->getArquivo());
        }
        $this->responderSemConteudo();
    }

    /**
     * Numa transação: trava as variações do produto (id crescente, como o pedido), confere se há item de pedido ou reserva
     * e só então apaga. Devolve REMOCAO_FEITA, REMOCAO_VENDIDO ou REMOCAO_ERRO.
     */
    private function apagarSemVenda($produto) {
        if (!Conexao::iniciarTransacao()) {
            return self::REMOCAO_ERRO;
        }

        try {
            $persistenciaVariacao = new PersistenciaVariacao();
            $variacoes = $persistenciaVariacao->getByProduto($produto->getId());
            $ids = [];
            if ($variacoes !== null) {
                foreach ($variacoes as $variacao) {
                    $ids[] = (int) $variacao->getId();
                }
            }
            $vendas = null;
            $reservas = null;
            if ($variacoes !== null && $persistenciaVariacao->bloquear($ids) !== null) {
                $persistenciaItem = new PersistenciaItem();
                $persistenciaReserva = new PersistenciaReserva();
                $vendas = $persistenciaItem->contarPorProduto($produto->getId());
                $reservas = $persistenciaReserva->contarPorProduto($produto->getId());
            }

            if ($vendas !== null && $reservas !== null) {
                if ($vendas > 0 || $reservas > 0) {
                    Conexao::desfazerTransacao();
                    return self::REMOCAO_VENDIDO;
                }
                $persistencia = new PersistenciaProduto();
                if ($persistencia->delete($produto) && Conexao::confirmarTransacao()) {
                    return self::REMOCAO_FEITA;
                }
            }
        } catch (Throwable $ex) {
            Log::erro("Erro ao remover produto", $ex);
        }

        Conexao::desfazerTransacao();
        return self::REMOCAO_ERRO;
    }

    /**
     * Lê e valida os campos do formulário "Cadastrar produto" e devolve o model preenchido.
     */
    private function lerProduto($validate) {
        $nome = $this->getTexto("nome");
        $sku = $this->getTexto("sku");
        $preco = $this->getDecimal("preco");
        $precoPromocional = $this->getDecimal("preco_promocional");
        $custo = $this->getDecimal("custo");
        $descricao = $this->getTexto("descricao");
        // Obrigatório: sem ele a edição publicaria um rascunho por engano.
        $status = ModelProduto::getStatusPorTexto($this->getTexto("status"));

        $validate->required("nome", $nome)->max("nome", $nome, self::TAMANHO_NOME);
        $validate->max("sku", $sku, self::TAMANHO_SKU);
        $validate->required("preco", $preco)->minValor("preco", $preco, 0)->maxValor("preco", $preco, self::PRECO_MAXIMO);
        $validate->minValor("preco_promocional", $precoPromocional, 0)->maxValor("preco_promocional", $precoPromocional, self::PRECO_MAXIMO);
        $validate->minValor("custo", $custo, 0)->maxValor("custo", $custo, self::PRECO_MAXIMO);
        $validate->max("descricao", $descricao, self::TAMANHO_DESCRICAO);
        if ($status === null) {
            $validate->addError("status", "Selecione Publicado, Rascunho ou Arquivado.");
        }

        $produto = new ModelProduto();
        $produto->setNome($nome);
        $produto->setSku($sku);
        $produto->setPreco($preco);
        $produto->setPrecoPromocional($precoPromocional);
        $produto->setCusto($custo);
        $produto->setDescricao($descricao);
        $produto->setStatus($status);
        $this->lerMedidas($produto, $validate);
        return $produto;
    }

    /**
     * Peso (kg, até 3 casas) e altura, largura e comprimento (cm, inteiros) do produto embalado, usados na cotação do frete.
     * Obrigatórios, pois a linha inteira é regravada; o peso vai para o model no formato do banco ("0.300").
     */
    private function lerMedidas($produto, $validate) {
        $peso = $this->getDecimal("peso");
        if ($peso === null || $peso < 0.001 || $peso > ModelProduto::PESO_MAXIMO) {
            $validate->addError("peso", "Informe um peso maior que zero e de até " . ModelProduto::PESO_MAXIMO . " kg.");
        } else {
            $produto->setPeso(number_format($peso, 3, ".", ""));
        }

        $altura = $this->lerMedida("altura", "a altura", $validate);
        $largura = $this->lerMedida("largura", "a largura", $validate);
        $comprimento = $this->lerMedida("comprimento", "o comprimento", $validate);
        $produto->setAltura($altura);
        $produto->setLargura($largura);
        $produto->setComprimento($comprimento);
    }

    /** Lê uma medida inteira de 1 ao máximo em cm; fora disso registra erro no campo. */
    private function lerMedida($campo, $rotulo, $validate) {
        $valor = $this->getInteiro($campo);
        if ($valor === null || $valor < 1 || $valor > ModelProduto::MEDIDA_MAXIMA) {
            $validate->addError($campo, "Informe " . $rotulo . " de 1 a " . ModelProduto::MEDIDA_MAXIMA . " cm.");
        }
        return $valor;
    }

    /**
     * Lê tamanhos[] (nomes) e devolve os ModelTamanho da grade, sem repetir; precisa de pelo menos um tamanho cadastrado.
     * Devolve null se deu erro no banco.
     */
    private function lerGrade($validate) {
        $nomes = $this->getListaTexto("tamanhos");
        $tamanhos = [];
        if (count($nomes) === 0) {
            $validate->addError("tamanhos", "Selecione pelo menos um tamanho para o produto.");
            return $tamanhos;
        }
        $persistencia = new PersistenciaTamanho();
        foreach ($nomes as $nome) {
            $tamanho = $persistencia->getByNome($nome);
            if ($tamanho === null && $persistencia->isErro()) {
                return null;
            }
            if ($tamanho === null) {
                $validate->addError("tamanhos", "Selecione só tamanhos cadastrados.");
                return [];
            }
            $tamanhos[(int) $tamanho->getId()] = $tamanho;
        }
        return array_values($tamanhos);
    }

    /**
     * Tamanho com estoque ou reserva ativa não sai da grade (variação vendida com estoque zero pode); roda na transação, com as variações travadas.
     * Devolve false se deu erro no banco.
     */
    private function validarGradeComEstoque($produto, $validate) {
        $persistenciaVariacao = new PersistenciaVariacao();
        $variacoes = $persistenciaVariacao->getByProduto($produto->getId(), true);
        if ($variacoes === null || !$persistenciaVariacao->carregarReservado($variacoes)) {
            return false;
        }
        $naGrade = [];
        foreach ($produto->getTamanhos() as $tamanho) {
            $naGrade[(int) $tamanho->getId()] = true;
        }
        $persistenciaTamanho = new PersistenciaTamanho();
        foreach ($variacoes as $variacao) {
            $comEstoque = (int) $variacao->getQuantidade() > 0;
            $reservado = (int) $variacao->getReservado() > 0;
            if (($comEstoque || $reservado) && !isset($naGrade[(int) $variacao->getIdTamanho()])) {
                $tamanho = $persistenciaTamanho->getById($variacao->getIdTamanho());
                $nome = "";
                if ($tamanho !== null) {
                    $nome = " " . $tamanho->getNome();
                }
                if ($reservado) {
                    $validate->addError("tamanhos", "O tamanho" . $nome . " está reservado em pedidos aguardando pagamento. Ele não pode sair da grade agora.");
                } else {
                    $validate->addError("tamanhos", "O tamanho" . $nome . " ainda tem estoque. Zere o estoque antes de tirá-lo da grade.");
                }
                return true;
            }
        }
        return true;
    }

    /**
     * Grava uma linha da grade para cada tamanho do produto; false se alguma falhar.
     */
    private function gravarGrade($produto) {
        $persistencia = new PersistenciaGrade();
        foreach ($produto->getTamanhos() as $tamanho) {
            $grade = new ModelGrade();
            $grade->setIdProduto($produto->getId());
            $grade->setIdTamanho($tamanho->getId());
            if ($persistencia->insere($grade) === null) {
                return false;
            }
        }
        return true;
    }

    /**
     * Na alteração, mantém as linhas da grade que continuam, grava só os tamanhos novos e apaga os desmarcados.
     * Retorna false se alguma operação falhar.
     */
    private function sincronizarGrade($produto) {
        $persistencia = new PersistenciaGrade();
        $atuais = $persistencia->getByProduto($produto->getId());
        if ($atuais === null) {
            return false;
        }

        $marcados = [];
        foreach ($produto->getTamanhos() as $tamanho) {
            $marcados[(int) $tamanho->getId()] = true;
        }
        $existentes = [];
        foreach ($atuais as $grade) {
            $idTamanho = (int) $grade->getIdTamanho();
            if (!isset($marcados[$idTamanho])) {
                if (!$persistencia->delete($grade)) {
                    return false;
                }
            } else {
                $existentes[$idTamanho] = true;
            }
        }

        foreach ($produto->getTamanhos() as $tamanho) {
            if (!isset($existentes[(int) $tamanho->getId()])) {
                $grade = new ModelGrade();
                $grade->setIdProduto($produto->getId());
                $grade->setIdTamanho($tamanho->getId());
                if ($persistencia->insere($grade) === null) {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * Troca o nome da modelagem vindo da tela pelo id; nome vazio deixa sem modelagem. Devolve false se deu erro no banco.
     */
    private function aplicarModelagem($produto, $validate) {
        $nomeModelagem = $this->getTexto("modelagem");
        if ($nomeModelagem !== null) {
            $persistencia = new PersistenciaModelagem();
            $modelagem = $persistencia->getByNome($nomeModelagem);
            if ($modelagem === null && $persistencia->isErro()) {
                return false;
            }
            if ($modelagem === null) {
                $validate->addError("modelagem", "Selecione uma modelagem cadastrada.");
            } else {
                $produto->setIdModelagem($modelagem->getId());
            }
        }
        return true;
    }

    /**
     * Troca o nome da categoria vindo da tela pelo id; vazio deixa sem categoria. Categoria inativa só vale se for a que o
     * produto já tem (idAtual). Devolve false se deu erro no banco.
     */
    private function aplicarCategoria($produto, $validate, $idAtual) {
        // F03: com "categorias" desligada o campo é ignorado e o produto mantém a categoria que já tem (nunca a apaga).
        $funcionalidade = new PersistenciaFuncionalidade();
        if (!$funcionalidade->isAtiva(ModelFuncionalidade::CHAVE_CATEGORIAS)) {
            if ($idAtual !== null) {
                $produto->setIdCategoria($idAtual);
            }
            return true;
        }
        $nomeCategoria = $this->getTexto("categoria");
        if ($nomeCategoria === null) {
            return true;
        }
        $persistencia = new PersistenciaCategoria();
        $categoria = $persistencia->getByNome($nomeCategoria);
        if ($categoria === null && $persistencia->isErro()) {
            return false;
        }
        if ($categoria === null) {
            $validate->addError("categoria", "Selecione uma categoria cadastrada.");
            return true;
        }
        $mantida = $idAtual !== null && (int) $idAtual === (int) $categoria->getId();
        if (!$categoria->isAtivo() && !$mantida) {
            $validate->addError("categoria", "Esta categoria está inativa. Selecione outra.");
            return true;
        }
        $produto->setIdCategoria($categoria->getId());
        return true;
    }

    /**
     * SKU único e preço promocional menor que o preço normal. Devolve false se deu erro no banco.
     */
    private function validarRegras($produto, $validate) {
        if ($produto->getSku() !== null) {
            $persistencia = new PersistenciaProduto();
            $existente = $persistencia->getBySku($produto->getSku());
            if ($existente === null && $persistencia->isErro()) {
                return false;
            }
            if ($existente !== null && (int) $existente->getId() !== (int) $produto->getId()) {
                $validate->addError("sku", self::MENSAGEM_SKU_DUPLICADO);
            }
        }

        $preco = $produto->getPreco();
        $promocional = $produto->getPrecoPromocional();
        if ($preco !== null && $promocional !== null && (float) $promocional >= (float) $preco) {
            $validate->addError("preco_promocional", "O preço promocional deve ser menor que o preço normal.");
        }
        return true;
    }

    /** Confere o limite e o tipo/tamanho de cada imagem enviada, registrando os erros no Validate. */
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
     * Imagens atuais do produto como mapa nome do arquivo => ModelImagem, ou null se deu erro no banco.
     */
    private function getMapaImagens($idProduto) {
        $persistencia = new PersistenciaImagem();
        $imagens = $persistencia->getByProduto($idProduto);
        if ($imagens === null) {
            return null;
        }
        $mapa = [];
        foreach ($imagens as $imagem) {
            $mapa[$imagem->getArquivo()] = $imagem;
        }
        return $mapa;
    }

    /**
     * A galeria final tem até 10 imagens, um "nova" para cada arquivo enviado e só imagens atuais deste produto, sem repetir.
     */
    private function validarOrdemImagens($ordem, $novas, $atuais, $validate) {
        if (count($ordem) > self::LIMITE_IMAGENS) {
            $validate->addError("imagens", "Cada produto pode ter no máximo " . self::LIMITE_IMAGENS . " imagens.");
            return;
        }

        $quantidadeNovas = 0;
        $usadas = [];
        foreach ($ordem as $item) {
            if ($item === self::NOVA_IMAGEM) {
                $quantidadeNovas++;
            } else if (!isset($atuais[$item]) || isset($usadas[$item])) {
                $validate->addError("imagens", "A galeria de imagens mudou. Feche e abra o produto novamente.");
                return;
            } else {
                $usadas[$item] = true;
            }
        }
        if ($quantidadeNovas !== count($novas)) {
            $validate->addError("imagens", "Não foi possível ler as imagens enviadas. Tente novamente.");
        }
    }

    /**
     * Grava produto, grade e imagens numa transação. Se algo falhar, desfaz o banco e apaga os arquivos gravados.
     * SKU gravado por outra requisição no meio do caminho vai para o Validate.
     */
    private function gravarProdutoComImagens($produto, $imagens, $validate) {
        if (!Conexao::iniciarTransacao()) {
            return false;
        }

        $gravadas = [];
        try {
            $persistenciaProduto = new PersistenciaProduto();
            $sucesso = $persistenciaProduto->insere($produto) !== null && $this->gravarGrade($produto);

            foreach ($imagens as $ordem => $arquivo) {
                if ($sucesso) {
                    $nome = $this->salvarNovaImagem($produto->getId(), $arquivo, $ordem);
                    $sucesso = $nome !== null;
                }
                if ($sucesso) {
                    $gravadas[] = $nome;
                }
            }

            if ($sucesso && Conexao::confirmarTransacao()) {
                return true;
            }
            if ($persistenciaProduto->isDuplicidade()) {
                $validate->addError("sku", self::MENSAGEM_SKU_DUPLICADO);
            }
        } catch (Throwable $ex) {
            Log::erro("Erro ao cadastrar produto", $ex);
        }

        $this->desfazerGravacao($gravadas);
        return false;
    }

    /**
     * Grava dados e grade e aplica a nova galeria; os arquivos que saíram só são apagados depois do commit.
     * Devolve false se falhar; regra violada (tamanho com estoque, SKU repetido) vai para o Validate.
     */
    private function gravarAlteracao($atual, $produto, $editarImagens, $ordem, $novas, $atuais, $validate) {
        if (!Conexao::iniciarTransacao()) {
            return false;
        }

        $gravadas = [];
        $removidas = [];
        try {
            $persistenciaProduto = new PersistenciaProduto();
            $persistenciaImagem = new PersistenciaImagem();
            $sucesso = $this->validarGradeComEstoque($produto, $validate) && $validate->check();
            $sucesso = $sucesso && $persistenciaProduto->altera($produto) && $this->sincronizarGrade($produto);
            $sucesso = $sucesso && $this->auditarProduto($atual, $produto);

            if ($editarImagens) {
                $mantidas = [];
                $indiceNova = 0;
                foreach ($ordem as $posicao => $item) {
                    if ($sucesso && $item === self::NOVA_IMAGEM) {
                        $nome = $this->salvarNovaImagem($produto->getId(), $novas[$indiceNova], $posicao);
                        $indiceNova++;
                        $sucesso = $nome !== null;
                        if ($sucesso) {
                            $gravadas[] = $nome;
                        }
                    } else if ($sucesso) {
                        $imagem = $atuais[$item];
                        $imagem->setOrdem($posicao);
                        $sucesso = $persistenciaImagem->altera($imagem);
                        $mantidas[$item] = true;
                    }
                }
                foreach ($atuais as $arquivo => $imagem) {
                    if ($sucesso && !isset($mantidas[$arquivo])) {
                        $sucesso = $persistenciaImagem->delete($imagem);
                        $removidas[] = $arquivo;
                    }
                }
            }

            if ($sucesso && Conexao::confirmarTransacao()) {
                foreach ($removidas as $nome) {
                    Upload::remover($this->getDiretorioImagens(), $nome);
                }
                return true;
            }
            if ($persistenciaProduto->isDuplicidade()) {
                $validate->addError("sku", self::MENSAGEM_SKU_DUPLICADO);
            }
        } catch (Throwable $ex) {
            Log::erro("Erro ao alterar produto", $ex);
        }

        $this->desfazerGravacao($gravadas);
        return false;
    }

    /**
     * Auditoria da alteração, na mesma transação: custo, preços (normal e promocional) e situação na vitrine, só quando mudaram.
     * Descrição, SKU, grade e galeria não são auditados.
     */
    private function auditarProduto($atual, $produto) {
        return $this->auditarAlteracao(ModelAuditoria::PRODUTO_CUSTO, ModelAuditoria::ENTIDADE_PRODUTO, $produto->getId(), $atual->getRecorteCustoAuditoria(), $produto->getRecorteCustoAuditoria())
            && $this->auditarAlteracao(ModelAuditoria::PRODUTO_PRECO, ModelAuditoria::ENTIDADE_PRODUTO, $produto->getId(), $atual->getRecortePrecoAuditoria(), $produto->getRecortePrecoAuditoria())
            && $this->auditarAlteracao(ModelAuditoria::PRODUTO_STATUS, ModelAuditoria::ENTIDADE_PRODUTO, $produto->getId(), $atual->getRecorteStatusAuditoria(), $produto->getRecorteStatusAuditoria());
    }

    /**
     * Grava o arquivo na pasta e a linha na tabela imagem; devolve o nome gerado ou null (sem deixar arquivo solto).
     */
    private function salvarNovaImagem($idProduto, $arquivo, $ordem) {
        $nome = Upload::salvarImagem($arquivo, $this->getDiretorioImagens());
        if ($nome === null) {
            return null;
        }

        $imagem = new ModelImagem();
        $imagem->setIdProduto($idProduto);
        $imagem->setArquivo($nome);
        $imagem->setOrdem($ordem);
        $persistencia = new PersistenciaImagem();
        if ($persistencia->insere($imagem) === null) {
            Upload::remover($this->getDiretorioImagens(), $nome);
            return null;
        }
        return $nome;
    }

    /**
     * Desfaz a transação e apaga os arquivos gravados nela.
     */
    private function desfazerGravacao($gravadas) {
        Conexao::desfazerTransacao();
        foreach ($gravadas as $nome) {
            Upload::remover($this->getDiretorioImagens(), $nome);
        }
    }

    /**
     * Busca o produto pelo id já com modelagem, variações e imagens; null se não existe ou se deu erro no banco.
     */
    private function carregarProduto($id) {
        $persistencia = new PersistenciaProduto();
        $produto = $persistencia->getById($id);
        if ($produto === null || $persistencia->carregarRelacionamentos([$produto]) === null) {
            return null;
        }
        $produto->setComCusto(true);
        return $produto;
    }

    /** Pasta no disco das imagens de produto. */
    private function getDiretorioImagens() {
        return Upload::getDiretorio(ModelImagem::PASTA);
    }

}
