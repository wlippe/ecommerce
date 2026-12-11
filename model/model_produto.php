<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Dinheiro;

/**
 * Produto da vitrine: dados básicos e preços. Imagens, variações e grade de tamanhos ficam em tabelas próprias e são
 * carregadas em modelagem/variacoes/imagens/tamanhos por PersistenciaProduto::carregarRelacionamentos.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ModelProduto implements JsonSerializable {

    const STATUS_RASCUNHO = 0;
    const STATUS_PUBLICADO = 1;
    // Arquivado: fora da loja (catálogo, carrinho e pedido), mas continua no painel com pedidos e histórico.
    const STATUS_ARQUIVADO = 2;
    const STATUS_TEXTO_RASCUNHO = "rascunho";
    const STATUS_TEXTO_PUBLICADO = "ativo";
    const STATUS_TEXTO_ARQUIVADO = "arquivado";
    // Peso (kg) e medidas (cm) do produto embalado, para a cotação do frete; o padrão é uma camiseta dobrada.
    const PESO_PADRAO = "0.300";
    const ALTURA_PADRAO = 2;
    const LARGURA_PADRAO = 20;
    const COMPRIMENTO_PADRAO = 30;
    const PESO_MAXIMO = 30;
    const MEDIDA_MAXIMA = 100;

    private $id;
    private $nome;
    private $sku;
    private $idModelagem;
    private $idCategoria;
    private $preco;
    private $precoPromocional;
    private $custo;
    private $status = self::STATUS_PUBLICADO;
    private $descricao;
    private $peso = self::PESO_PADRAO;
    private $altura = self::ALTURA_PADRAO;
    private $largura = self::LARGURA_PADRAO;
    private $comprimento = self::COMPRIMENTO_PADRAO;
    private $criadoEm;
    private $atualizadoEm;

    // Relacionamentos: não são colunas, a persistência não grava.
    private $modelagem = null;
    private $categoria = null;
    private $variacoes = [];
    private $imagens = [];
    // Só o painel (listar, cadastrar e alterar) leva o custo no JSON; a loja nunca.
    private $comCusto = false;
    // Só a página do produto leva o guia de medidas da modelagem no JSON (o catálogo não).
    private $comGuia = false;
    // E54: média (uma casa, null sem avaliação) e total das avaliações aprovadas; só a página do produto carrega (null = não carregado).
    private $avaliacaoMedia = null;
    private $avaliacaoTotal = null;
    // Grade: os tamanhos (ModelTamanho) que o produto tem, na ordem de exibição.
    private $tamanhos = [];

    /** Id do produto. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do produto. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Nome do produto. */
    public function getNome() {
        return $this->nome;
    }

    /** Define o nome do produto. */
    public function setNome($nome) {
        $this->nome = $nome;
        return $this;
    }

    /** SKU do produto (opcional e único). */
    public function getSku() {
        return $this->sku;
    }

    /** Define o SKU do produto (opcional e único). */
    public function setSku($sku) {
        $this->sku = $sku;
        return $this;
    }

    /** Id da modelagem. */
    public function getIdModelagem() {
        return $this->idModelagem;
    }

    /** Define o id da modelagem. */
    public function setIdModelagem($idModelagem) {
        $this->idModelagem = $idModelagem;
        return $this;
    }

    /** Id da categoria (null: sem categoria). */
    public function getIdCategoria() {
        return $this->idCategoria;
    }

    /** Define o id da categoria (null: sem categoria). */
    public function setIdCategoria($idCategoria) {
        $this->idCategoria = $idCategoria;
        return $this;
    }

    /** Preço normal, em reais. */
    public function getPreco() {
        return $this->preco;
    }

    /** Define o preço normal, em reais. */
    public function setPreco($preco) {
        $this->preco = $preco;
        return $this;
    }

    /** Preço promocional, em reais (null: sem promoção). */
    public function getPrecoPromocional() {
        return $this->precoPromocional;
    }

    /** Define o preço promocional, em reais (null: sem promoção). */
    public function setPrecoPromocional($precoPromocional) {
        $this->precoPromocional = $precoPromocional;
        return $this;
    }

    /** Custo do produto, em reais (null: não informado; só sai no JSON do painel). */
    public function getCusto() {
        return $this->custo;
    }

    /** Define o custo do produto, em reais (null: não informado; só sai no JSON do painel). */
    public function setCusto($custo) {
        $this->custo = $custo;
        return $this;
    }

    /** Liga o custo no JSON (só o painel; a loja nunca o recebe). */
    public function setComCusto($comCusto) {
        $this->comCusto = $comCusto;
        return $this;
    }

    /** Status na loja (STATUS_*). */
    public function getStatus() {
        return $this->status;
    }

    /** Define o status na loja (STATUS_*). */
    public function setStatus($status) {
        $this->status = $status;
        return $this;
    }

    /** Descrição do produto. */
    public function getDescricao() {
        return $this->descricao;
    }

    /** Define a descrição do produto. */
    public function setDescricao($descricao) {
        $this->descricao = $descricao;
        return $this;
    }

    /** Peso do produto embalado, em kg. */
    public function getPeso() {
        return $this->peso;
    }

    /** Define o peso do produto embalado, em kg. */
    public function setPeso($peso) {
        $this->peso = $peso;
        return $this;
    }

    /** Altura da embalagem, em cm. */
    public function getAltura() {
        return $this->altura;
    }

    /** Define a altura da embalagem, em cm. */
    public function setAltura($altura) {
        $this->altura = $altura;
        return $this;
    }

    /** Largura da embalagem, em cm. */
    public function getLargura() {
        return $this->largura;
    }

    /** Define a largura da embalagem, em cm. */
    public function setLargura($largura) {
        $this->largura = $largura;
        return $this;
    }

    /** Comprimento da embalagem, em cm. */
    public function getComprimento() {
        return $this->comprimento;
    }

    /** Define o comprimento da embalagem, em cm. */
    public function setComprimento($comprimento) {
        $this->comprimento = $comprimento;
        return $this;
    }

    /** Data e hora de criação do registro. */
    public function getCriadoEm() {
        return $this->criadoEm;
    }

    /** Define a data e hora de criação do registro. */
    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /** Data e hora da última alteração do registro. */
    public function getAtualizadoEm() {
        return $this->atualizadoEm;
    }

    /** Define a data e hora da última alteração do registro. */
    public function setAtualizadoEm($atualizadoEm) {
        $this->atualizadoEm = $atualizadoEm;
        return $this;
    }

    /** Modelagem do produto (relacionamento). */
    public function getModelagem() {
        return $this->modelagem;
    }

    /** Define a modelagem do produto (relacionamento). */
    public function setModelagem($modelagem) {
        $this->modelagem = $modelagem;
        return $this;
    }

    /** Liga o guia de medidas da modelagem no JSON (só a página do produto). */
    public function setComGuia($comGuia) {
        $this->comGuia = $comGuia;
        return $this;
    }

    /** Média das avaliações aprovadas (uma casa; null sem avaliação ou sem carregar). */
    public function getAvaliacaoMedia() {
        return $this->avaliacaoMedia;
    }

    /** Define a média das avaliações aprovadas (uma casa; null sem avaliação ou sem carregar). */
    public function setAvaliacaoMedia($avaliacaoMedia) {
        $this->avaliacaoMedia = $avaliacaoMedia;
        return $this;
    }

    /** Total de avaliações aprovadas (null: não carregado). */
    public function getAvaliacaoTotal() {
        return $this->avaliacaoTotal;
    }

    /** Define o total de avaliações aprovadas (null: não carregado). */
    public function setAvaliacaoTotal($avaliacaoTotal) {
        $this->avaliacaoTotal = $avaliacaoTotal;
        return $this;
    }

    /** Categoria do produto (relacionamento). */
    public function getCategoria() {
        return $this->categoria;
    }

    /** Define a categoria do produto (relacionamento). */
    public function setCategoria($categoria) {
        $this->categoria = $categoria;
        return $this;
    }

    /** Variações (cor x tamanho) com o estoque. */
    public function getVariacoes() {
        return $this->variacoes;
    }

    /** Define as variações (cor x tamanho) com o estoque. */
    public function setVariacoes($variacoes) {
        $this->variacoes = $variacoes;
        return $this;
    }

    /** Imagens da galeria (a primeira é a capa). */
    public function getImagens() {
        return $this->imagens;
    }

    /** Define as imagens da galeria (a primeira é a capa). */
    public function setImagens($imagens) {
        $this->imagens = $imagens;
        return $this;
    }

    /** Grade de tamanhos do produto. */
    public function getTamanhos() {
        return $this->tamanhos;
    }

    /** Define a grade de tamanhos do produto. */
    public function setTamanhos($tamanhos) {
        $this->tamanhos = $tamanhos;
        return $this;
    }

    /**
     * Nomes dos tamanhos da grade, na ordem de exibição.
     */
    public function getNomesTamanhos() {
        $nomes = [];
        foreach ($this->tamanhos as $tamanho) {
            $nomes[] = $tamanho->getNome();
        }
        return $nomes;
    }

    /** Produto visível na loja (status publicado). */
    public function isPublicado() {
        return (int) $this->status === self::STATUS_PUBLICADO;
    }

    /** Produto arquivado: fora da loja, mas com pedidos, estoque e histórico preservados. */
    public function isArquivado() {
        return (int) $this->status === self::STATUS_ARQUIVADO;
    }

    /**
     * Slug do nome para o endereço da página do produto (não é coluna): minúsculas, sem acento, letras e números separados
     * por hífen, até 80 caracteres; nome sem letra nem número vira "produto".
     */
    public function getSlug() {
        $texto = mb_strtolower((string) $this->nome, "UTF-8");
        $texto = strtr($texto, [
            "á" => "a", "à" => "a", "â" => "a", "ã" => "a", "ä" => "a", "é" => "e", "è" => "e", "ê" => "e", "ë" => "e",
            "í" => "i", "ì" => "i", "î" => "i", "ï" => "i", "ó" => "o", "ò" => "o", "ô" => "o", "õ" => "o", "ö" => "o",
            "ú" => "u", "ù" => "u", "û" => "u", "ü" => "u", "ç" => "c", "ñ" => "n"
        ]);
        $texto = trim(preg_replace("/[^a-z0-9]+/", "-", $texto), "-");
        $texto = trim(substr($texto, 0, 80), "-");
        if ($texto === "") {
            return "produto";
        }
        return $texto;
    }

    /**
     * Caminho da página do produto: /produto/<slug>-<id>.
     */
    public function getCaminho() {
        return "/produto/" . $this->getSlug() . "-" . (int) $this->id;
    }

    /**
     * Converte o valor da tela ("ativo"/ "rascunho" / "arquivado") no status do banco; null se não reconhecer.
     */
    public static function getStatusPorTexto($texto) {
        if ($texto === self::STATUS_TEXTO_PUBLICADO) {
            return self::STATUS_PUBLICADO;
        }
        if ($texto === self::STATUS_TEXTO_RASCUNHO) {
            return self::STATUS_RASCUNHO;
        }
        if ($texto === self::STATUS_TEXTO_ARQUIVADO) {
            return self::STATUS_ARQUIVADO;
        }
        return null;
    }

    /**
     * Status no formato usado pela tela: "ativo", "rascunho" ou "arquivado".
     */
    public function getStatusTexto() {
        if ($this->isPublicado()) {
            return self::STATUS_TEXTO_PUBLICADO;
        }
        if ($this->isArquivado()) {
            return self::STATUS_TEXTO_ARQUIVADO;
        }
        return self::STATUS_TEXTO_RASCUNHO;
    }

    /**
     * Unidades disponíveis para compra (físico menos reservas ativas) somadas de todas as variações; as variações precisam estar carregadas.
     */
    public function getDisponivelTotal() {
        $total = 0;
        foreach ($this->variacoes as $variacao) {
            $total += $variacao->getDisponivel();
        }
        return $total;
    }

    /**
     * Está em promoção quando há preço promocional maior que zero (mesma regra do catálogo).
     */
    public function isPromocao() {
        return $this->precoPromocional !== null && (float) $this->precoPromocional > 0;
    }

    /**
     * Preço cobrado: o promocional quando em promoção, senão o normal.
     */
    public function getPrecoEfetivo() {
        if ($this->isPromocao()) {
            return (float) $this->precoPromocional;
        }
        return (float) $this->preco;
    }

    /**
     * Preço cobrado em centavos inteiros, lido do decimal do banco sem passar por float (contas do carrinho).
     */
    public function getPrecoEfetivoCentavos() {
        if ($this->isPromocao()) {
            return Dinheiro::paraCentavos($this->precoPromocional);
        }
        return Dinheiro::paraCentavos($this->preco);
    }

    /**
     * Preço normal em centavos inteiros (o riscado do carrinho quando há promoção).
     */
    public function getPrecoCentavos() {
        return Dinheiro::paraCentavos($this->preco);
    }

    /**
     * Custo em centavos inteiros, ou null se o produto não tem custo informado.
     */
    public function getCustoCentavos() {
        if ($this->custo === null || $this->custo === "") {
            return null;
        }
        return Dinheiro::paraCentavos($this->custo);
    }

    /**
     * Margem unitária em centavos (preço cobrado menos o custo); null sem custo. Pode ser negativa.
     */
    public function getMargemCentavos() {
        $custo = $this->getCustoCentavos();
        if ($custo === null) {
            return null;
        }
        return $this->getPrecoEfetivoCentavos() - $custo;
    }

    /**
     * Soma das quantidades de todas as variações.
     */
    public function getEstoqueTotal() {
        $total = 0;
        foreach ($this->variacoes as $variacao) {
            $total += (int) $variacao->getQuantidade();
        }
        return $total;
    }

    /**
     * Nomes das cores das variações, sem repetir, na ordem em que aparecem.
     */
    public function getNomesCores() {
        $nomes = [];
        foreach ($this->variacoes as $variacao) {
            $cor = $variacao->getCor();
            if ($cor !== null && !in_array($cor->getNome(), $nomes, true)) {
                $nomes[] = $cor->getNome();
            }
        }
        return $nomes;
    }

    /**
     * Nome do arquivo da capa (primeira imagem), ou null: é o que o item do pedido guarda na fotografia.
     */
    public function getArquivoCapa() {
        if (empty($this->imagens)) {
            return null;
        }
        return $this->imagens[0]->getArquivo();
    }

    /**
     * Endereço da capa (primeira imagem), ou null se o produto não tem imagens.
     */
    public function getUrlCapa() {
        if (empty($this->imagens)) {
            return null;
        }
        return $this->imagens[0]->getUrl();
    }

    /**
     * Recorte de preços para a auditoria (mapa campo => valor), com valores de duas casas; sem promoção, o promocional é null.
     */
    public function getRecortePrecoAuditoria() {
        $promocional = null;
        if ($this->isPromocao()) {
            $promocional = round((float) $this->precoPromocional, 2);
        }
        return [
            "preco" => round((float) $this->preco, 2),
            "precoPromocional" => $promocional
        ];
    }

    /**
     * Recorte do custo para a auditoria (mapa campo => valor com duas casas); sem custo, null.
     */
    public function getRecorteCustoAuditoria() {
        $custo = null;
        if ($this->custo !== null && $this->custo !== "") {
            $custo = round((float) $this->custo, 2);
        }
        return ["custo" => $custo];
    }

    /**
     * Recorte da situação na vitrine ("ativo", "rascunho" ou "arquivado") para a auditoria.
     */
    public function getRecorteStatusAuditoria() {
        return ["status" => $this->getStatusTexto()];
    }

    /**
     * Formato único da API (painel e catálogo): estoqueTotal é o físico; cores traz o disponível (físico menos reservas ativas) e o id da variação por tamanho;
     * peso em kg, medidas em cm e custo só com setComCusto(true).
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $nomeModelagem = null;
        if ($this->modelagem !== null) {
            $nomeModelagem = $this->modelagem->getNome();
        }

        $guiaModelagem = null;
        if ($this->comGuia && $this->modelagem !== null) {
            $guiaModelagem = $this->modelagem->getGuia();
        }

        $nomeCategoria = null;
        if ($this->categoria !== null) {
            $nomeCategoria = $this->categoria->getNome();
        }

        $precoPromocional = null;
        if ($this->isPromocao()) {
            $precoPromocional = (float) $this->precoPromocional;
        }

        $imagens = [];
        foreach ($this->imagens as $imagem) {
            $imagens[] = $imagem->getUrl();
        }

        $json = [
            "id" => (int) $this->id,
            "caminho" => $this->getCaminho(),
            "nome" => $this->nome,
            "sku" => $this->sku,
            "modelagem" => $nomeModelagem,
            "modelagemGuia" => $guiaModelagem,
            "categoria" => $nomeCategoria,
            "resumoCores" => implode(", ", $this->getNomesCores()),
            "preco" => (float) $this->preco,
            "precoPromocional" => $precoPromocional,
            "status" => $this->getStatusTexto(),
            "estoqueTotal" => $this->getEstoqueTotal(),
            "capa" => $this->getUrlCapa(),
            "descricao" => $this->descricao,
            "peso" => (float) $this->peso,
            "altura" => (int) $this->altura,
            "largura" => (int) $this->largura,
            "comprimento" => (int) $this->comprimento,
            "cores" => $this->getCoresComEstoque(),
            "tamanhos" => $this->getNomesTamanhos(),
            "imagens" => $imagens
        ];
        // E54: média e total das avaliações aprovadas, só quando carregados (produto público de GET /api/catalogo/produto).
        if ($this->avaliacaoTotal !== null) {
            $json["avaliacaoMedia"] = $this->avaliacaoMedia;
            $json["avaliacaoTotal"] = (int) $this->avaliacaoTotal;
        }
        // Custo só com setComCusto(true), ligado apenas nas respostas do painel.
        if ($this->comCusto) {
            $custo = null;
            if ($this->custo !== null && $this->custo !== "") {
                $custo = (float) $this->custo;
            }
            $json["custo"] = $custo;
        }
        return $json;
    }

    /**
     * Agrupa as variações por cor para o JSON: cada cor com os mapas tamanho => disponível e tamanho => id da variação.
     */
    private function getCoresComEstoque() {
        $cores = [];
        foreach ($this->variacoes as $variacao) {
            $cor = $variacao->getCor();
            $tamanho = $variacao->getTamanho();
            if ($cor === null || $tamanho === null) {
                continue;
            }
            $chave = (int) $cor->getId();
            if (!isset($cores[$chave])) {
                $cores[$chave] = [
                    "nome" => $cor->getNome(),
                    "hex" => $cor->getHex(),
                    "estoque" => [],
                    "variacoes" => []
                ];
            }
            $cores[$chave]["estoque"][$tamanho->getNome()] = $variacao->getDisponivel();
            $cores[$chave]["variacoes"][$tamanho->getNome()] = (int) $variacao->getId();
        }

        $lista = [];
        foreach ($cores as $cor) {
            $cor["estoque"] = (object) $cor["estoque"];
            $cor["variacoes"] = (object) $cor["variacoes"];
            $lista[] = $cor;
        }
        return $lista;
    }

}
