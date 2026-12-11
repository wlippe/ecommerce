<?php

namespace Utils;

use Exception;
use const URL_SITE;

/**
 * Bloco de SEO do <head> de uma página (title, description, canonical, Open Graph e JSON-LD) e peças do sitemap e do robots.
 * O canonical e as imagens usam sempre o URL_SITE, nunca o Host da requisição; todo texto sai escapado.
 * @author Walter Felipe Bachmann
 * @since 29/11/2026
 */
class Seo {

    const TAMANHO_DESCRICAO = 160;

    private $titulo = "";
    private $descricao = "";
    private $caminho = "/";
    private $tipo = "website";
    private $nomeSite = "";
    private $imagem = null;
    private $jsonLd = [];

    /** Define o título da página. */
    public function setTitulo($titulo) {
        $this->titulo = (string) $titulo;
        return $this;
    }

    /** Define a descrição, em uma linha e cortada no limite. */
    public function setDescricao($descricao) {
        $this->descricao = self::resumir($descricao);
        return $this;
    }

    /** Define o caminho canônico da página. */
    public function setCaminho($caminho) {
        $this->caminho = (string) $caminho;
        return $this;
    }

    /** Define o tipo do Open Graph. */
    public function setTipo($tipo) {
        $this->tipo = (string) $tipo;
        return $this;
    }

    /** Define o nome da loja no Open Graph. */
    public function setNomeSite($nomeSite) {
        $this->nomeSite = (string) $nomeSite;
        return $this;
    }

    /**
     * Imagem do og:image (endereço absoluto ou caminho do site); null não escreve a tag.
     */
    public function setImagem($imagem) {
        if ($imagem === null || $imagem === "") {
            $this->imagem = null;
        } else {
            $this->imagem = self::getUrlAbsoluta($imagem);
        }
        return $this;
    }

    /**
     * Acrescenta um bloco JSON-LD já montado (texto de jsonLdProduto, jsonLdPerguntas ou jsonLdLoja); null é ignorado.
     */
    public function adicionarJsonLd($json) {
        if ($json !== null && $json !== "") {
            $this->jsonLd[] = $json;
        }
        return $this;
    }

    /**
     * Linhas do <head>: title, description, canonical, Open Graph e os blocos JSON-LD.
     */
    public function renderizar() {
        $url = self::getUrlAbsoluta($this->caminho);
        $linhas = [];
        $linhas[] = "<title>" . self::escapar($this->titulo) . "</title>";
        $linhas[] = "<meta name=\"description\" content=\"" . self::escapar($this->descricao) . "\">";
        $linhas[] = "<link rel=\"canonical\" href=\"" . self::escapar($url) . "\">";
        $linhas[] = "<meta property=\"og:title\" content=\"" . self::escapar($this->titulo) . "\">";
        $linhas[] = "<meta property=\"og:description\" content=\"" . self::escapar($this->descricao) . "\">";
        $linhas[] = "<meta property=\"og:type\" content=\"" . self::escapar($this->tipo) . "\">";
        $linhas[] = "<meta property=\"og:url\" content=\"" . self::escapar($url) . "\">";
        $linhas[] = "<meta property=\"og:site_name\" content=\"" . self::escapar($this->nomeSite) . "\">";
        if ($this->imagem !== null) {
            $linhas[] = "<meta property=\"og:image\" content=\"" . self::escapar($this->imagem) . "\">";
        }
        foreach ($this->jsonLd as $json) {
            $linhas[] = "<script type=\"application/ld+json\">" . $json . "</script>";
        }
        return implode("\n  ", $linhas);
    }

    /**
     * JSON-LD Product (produto com variações e imagens carregadas): preço efetivo em BRL, InStock se alguma variação
     * tem disponível, marca = a loja. Com avaliações aprovadas (E54: total e média no produto) leva o aggregateRating e, nas
     * $avaliacoes recebidas (as mais recentes aprovadas), até 5 review com autor abreviado, nota e texto. Null se não conseguir converter.
     */
    public static function jsonLdProduto($produto, $loja, $descricao, $avaliacoes = []) {
        $imagens = [];
        foreach ($produto->getImagens() as $imagem) {
            $imagens[] = self::getUrlAbsoluta($imagem->getUrl());
        }
        $disponibilidade = "https://schema.org/OutOfStock";
        foreach ($produto->getVariacoes() as $variacao) {
            if ($variacao->getDisponivel() > 0) {
                $disponibilidade = "https://schema.org/InStock";
            }
        }
        $dados = [
            "@context" => "https://schema.org",
            "@type" => "Product",
            "name" => $produto->getNome(),
            "description" => $descricao
        ];
        if (count($imagens) > 0) {
            $dados["image"] = $imagens;
        }
        if ($produto->getSku() !== null && $produto->getSku() !== "") {
            $dados["sku"] = $produto->getSku();
        }
        $dados["brand"] = ["@type" => "Brand", "name" => $loja->getNome()];
        $dados["offers"] = [
            "@type" => "Offer",
            "url" => self::getUrlAbsoluta($produto->getCaminho()),
            "price" => number_format($produto->getPrecoEfetivo(), 2, ".", ""),
            "priceCurrency" => "BRL",
            "availability" => $disponibilidade
        ];
        // E54: avaliações aprovadas (para tirar, apague este bloco e o parâmetro $avaliacoes).
        if ((int) $produto->getAvaliacaoTotal() > 0) {
            $dados["aggregateRating"] = [
                "@type" => "AggregateRating",
                "ratingValue" => number_format((float) $produto->getAvaliacaoMedia(), 1, ".", ""),
                "reviewCount" => (int) $produto->getAvaliacaoTotal(),
                "bestRating" => 5,
                "worstRating" => 1
            ];
            $revisoes = [];
            foreach (array_slice($avaliacoes, 0, 5) as $avaliacao) {
                $revisao = [
                    "@type" => "Review",
                    "author" => ["@type" => "Person", "name" => $avaliacao->getAutor()],
                    "reviewRating" => ["@type" => "Rating", "ratingValue" => (int) $avaliacao->getNota(), "bestRating" => 5, "worstRating" => 1]
                ];
                if ($avaliacao->getComentario() !== null && $avaliacao->getComentario() !== "") {
                    $revisao["reviewBody"] = $avaliacao->getComentario();
                }
                $revisoes[] = $revisao;
            }
            if (!empty($revisoes)) {
                $dados["review"] = $revisoes;
            }
        }
        return self::codificar($dados);
    }

    /**
     * JSON-LD FAQPage com as perguntas recebidas (só as ativas). Isolado das demais: sem perguntas devolve null.
     */
    public static function jsonLdPerguntas($perguntas) {
        if (empty($perguntas)) {
            return null;
        }
        $itens = [];
        foreach ($perguntas as $pergunta) {
            $itens[] = [
                "@type" => "Question",
                "name" => $pergunta->getPergunta(),
                "acceptedAnswer" => ["@type" => "Answer", "text" => $pergunta->getResposta()]
            ];
        }
        return self::codificar(["@context" => "https://schema.org", "@type" => "FAQPage", "mainEntity" => $itens]);
    }

    /**
     * JSON-LD da home: Organization e WebSite da loja (nome, logo, url e o Instagram em sameAs, se houver).
     */
    public static function jsonLdLoja($loja) {
        $url = self::getUrlAbsoluta("/");
        $organizacao = ["@type" => "Organization", "name" => $loja->getNome(), "url" => $url];
        if ($loja->getUrlLogo() !== null) {
            $organizacao["logo"] = self::getUrlAbsoluta($loja->getUrlLogo());
        }
        $instagram = $loja->getInstagram();
        if ($instagram !== null && $instagram !== "") {
            $organizacao["sameAs"] = ["https://www.instagram.com/" . rawurlencode($instagram)];
        }
        $site = ["@type" => "WebSite", "name" => $loja->getNome(), "url" => $url];
        return self::codificar(["@context" => "https://schema.org", "@graph" => [$organizacao, $site]]);
    }

    /**
     * Endereço absoluto: URL_SITE + caminho. Se já for absoluto (http/https), volta como está.
     */
    public static function getUrlAbsoluta($caminho) {
        $caminho = (string) $caminho;
        if (preg_match("/^https?:\/\//i", $caminho) === 1) {
            return $caminho;
        }
        return rtrim(URL_SITE, "/") . "/" . ltrim($caminho, "/");
    }

    /**
     * Uma entrada do sitemap (<url>) com o caminho do site e, se houver, a data da última alteração (AAAA-MM-DD).
     */
    public static function urlSitemap($caminho, $alteradoEm = null) {
        $texto = "<url><loc>" . self::escapar(self::getUrlAbsoluta($caminho)) . "</loc>";
        if ($alteradoEm !== null && preg_match("/^\d{4}-\d{2}-\d{2}/", (string) $alteradoEm, $partes) === 1) {
            $texto .= "<lastmod>" . $partes[0] . "</lastmod>";
        }
        return $texto . "</url>";
    }

    /**
     * Documento XML do sitemap com as entradas de urlSitemap.
     */
    public static function montarSitemap($entradas) {
        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n"
            . implode("\n", $entradas) . "\n</urlset>\n";
    }

    /**
     * Texto do robots.txt: bloqueia as áreas privadas e aponta o sitemap.
     */
    public static function montarRobots() {
        return "User-agent: *\nDisallow: /admin\nDisallow: /conta\nDisallow: /checkout\nDisallow: /api\nDisallow: /carrinho\n\n"
            . "Sitemap: " . self::getUrlAbsoluta("/sitemap.xml") . "\n";
    }

    /**
     * Texto numa linha só, cortado no tamanho de uma description (sem a marcação "## " dos subtítulos).
     */
    private static function resumir($texto) {
        $texto = trim((string) preg_replace("/\s+/u", " ", str_replace("## ", "", (string) $texto)));
        return mb_substr($texto, 0, self::TAMANHO_DESCRICAO, "UTF-8");
    }

    /** Escapa o texto para HTML. */
    private static function escapar($texto) {
        return htmlspecialchars((string) $texto, ENT_QUOTES, "UTF-8");
    }

    /** Codifica os dados em JSON seguro para dentro de um bloco script. */
    private static function codificar($dados) {
        try {
            return Json::encodeHtml($dados);
        } catch (Exception $ex) {
            Log::erro("Erro ao montar o JSON-LD", $ex);
            return null;
        }
    }

}
