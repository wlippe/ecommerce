<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\CorUtils;
use Utils\Upload;

/**
 * Dados da loja (registro único): nome, texto do rodapé, logo, cor principal, filtros exibidos no catálogo, WhatsApp
 * e o que o modal do produto mostra (informações e frases fixas). Também guarda os dados legais (razão social, CPF ou CNPJ,
 * endereço e contato), mostrados no rodapé, nos e-mails e na página de contato.
 * Usados no topo, rodapé, títulos, e-mails e na vitrine.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ModelLoja implements JsonSerializable {

    const NOME_PADRAO = "Incantum";
    const COR_PADRAO = "#e8620f";
    // Fundos: a página segue a cor principal (3,5% dela com branco); cards e menus são brancos.
    const PERCENTUAL_PAGINA_PADRAO = 3.5;
    const PERCENTUAL_CARDS_PADRAO = 3;
    const PERCENTUAL_MINIMO = 0;
    const PERCENTUAL_MAXIMO = 100;
    const PASTA_LOGO = "/logo";
    // Camiseta sem fundo do ícone da aba, pintada com a cor principal ({cor}); public/favicon.svg é a mesma na cor padrão.
    const FAVICON_SVG = "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 64 64\"><path d=\"M22 8 11 13 2 23l8 9 6-4v28h32V28l6 4 8-9-9-10-11-5c-2 5-6 8-10 8s-8-3-10-8z\" fill=\"{cor}\"/></svg>";
    const MENSAGEM_FLUTUANTE_PADRAO = "Olá! Tenho uma dúvida sobre as camisetas.";
    const MENSAGEM_PRODUTO_PADRAO = "Olá! Tenho interesse no produto {produto}, cor {cor}, tamanho {tamanho}.";
    const MODAL_ETIQUETA_PADRAO = "Detalhes do produto";
    const MODAL_OFERTA_PADRAO = "Oferta";
    const MODAL_INFORMATIVO_PADRAO = "Opções desabilitadas estão sem estoque no momento.";
    const MODAL_BOTAO_PADRAO = "Consultar pelo WhatsApp";
    const CARD_OFERTA_PADRAO = "Oferta";

    // Cantos da imagem do card onde o selo de oferta pode ficar.
    const POSICOES_OFERTA = ["superior-esquerdo", "superior-direito", "inferior-esquerdo", "inferior-direito"];
    const POSICAO_OFERTA_PADRAO = "superior-esquerdo";

    // Informações do card do catálogo que podem ser ligadas (campo do JSON sem o prefixo "card" => propriedade).
    const CAMPOS_CARD = [
        "preco" => "cardPreco",
        "desconto" => "cardDesconto",
        "selo" => "cardSelo",
        "cores" => "cardCores",
        "tamanhos" => "cardTamanhos",
        "modelagem" => "cardModelagem",
        "sku" => "cardSku",
        "descricao" => "cardDescricao",
        "oferta" => "cardOferta",
        "segundaImagem" => "cardSegundaImagem",
        "ultimas" => "cardUltimas"
    ];

    const FONTE_PADRAO = "Plus Jakarta Sans";
    const TAMANHO_FONTE_PADRAO = 16;
    const TAMANHO_FONTE_MINIMO = 10;
    const TAMANHO_FONTE_MAXIMO = 20;

    // Fontes aceitas (nome => família genérica de reserva); a lista da tela (LojaService) é a mesma.
    const FONTES = [
        "Plus Jakarta Sans" => "sans-serif",
        "Inter" => "sans-serif",
        "Roboto" => "sans-serif",
        "Open Sans" => "sans-serif",
        "Montserrat" => "sans-serif",
        "Poppins" => "sans-serif",
        "Nunito" => "sans-serif",
        "Raleway" => "sans-serif",
        "DM Sans" => "sans-serif",
        "Playfair Display" => "serif",
        "Arial" => "sans-serif",
        "Helvetica" => "sans-serif",
        "Verdana" => "sans-serif",
        "Tahoma" => "sans-serif",
        "Trebuchet MS" => "sans-serif",
        "Georgia" => "serif",
        "Times New Roman" => "serif",
        "Garamond" => "serif",
        "Courier New" => "monospace",
        "Comic Sans MS" => "cursive"
    ];

    // Fontes carregadas do Google Fonts; as demais já vêm instaladas no computador.
    const FONTES_WEB = ["Plus Jakarta Sans", "Inter", "Roboto", "Open Sans", "Montserrat", "Poppins", "Nunito", "Raleway", "DM Sans", "Playfair Display"];

    const TAMANHO_NOME = 40;
    const TAMANHO_SIGLA = 4;
    const TAMANHO_TEXTO_RODAPE = 60;
    const TAMANHO_MENSAGEM = 200;
    const TAMANHO_INSTAGRAM = 30;
    const TAMANHO_RAZAO_SOCIAL = 100;
    const TAMANHO_EMAIL_CONTATO = 150;
    const TAMANHO_MODAL_ETIQUETA = 40;
    const TAMANHO_MODAL_OFERTA = 20;
    const TAMANHO_MODAL_INFORMATIVO = 120;
    const TAMANHO_MODAL_BOTAO = 40;
    const TAMANHO_CARD_OFERTA = 20;

    private $id;
    private $nome = self::NOME_PADRAO;
    private $siglaPersonalizada;
    private $textoRodape;
    private $logo;
    private $corPrincipal = self::COR_PADRAO;
    private $corPagina = CorUtils::BRANCO;
    private $seguirPagina = 1;
    private $percentualPagina = self::PERCENTUAL_PAGINA_PADRAO;
    private $corCards = CorUtils::BRANCO;
    private $seguirCards = 0;
    private $percentualCards = self::PERCENTUAL_CARDS_PADRAO;
    private $fonte = self::FONTE_PADRAO;
    private $tamanhoFonte = self::TAMANHO_FONTE_PADRAO;
    private $filtroBusca = 1;
    private $filtroTamanho = 1;
    private $filtroModelagem = 0;
    private $filtroCategoria = 1;
    private $filtroCor = 0;
    private $filtroOrdem = 1;
    private $filtroPreco = 1;
    private $whatsapp;
    private $instagram;
    private $razaoSocial;
    private $documento;
    private $cep;
    private $logradouro;
    private $numero;
    private $complemento;
    private $bairro;
    private $cidade;
    private $uf;
    private $emailContato;
    private $telefoneContato;
    // Exibição: paginas liga todas as páginas institucionais; legais liga os dados legais e cada legaisXxx, o item (só some das telas, o dado continua salvo).
    private $paginas = 1;
    private $legais = 1;
    private $legaisRazaoSocial = 1;
    private $legaisDocumento = 1;
    private $legaisEndereco = 1;
    private $legaisEmail = 1;
    private $legaisTelefone = 1;
    private $mensagemFlutuante = self::MENSAGEM_FLUTUANTE_PADRAO;
    private $mensagemProduto = self::MENSAGEM_PRODUTO_PADRAO;
    private $modalImagens = 1;
    private $modalPreco = 1;
    private $modalOferta = 1;
    private $modalSku = 0;
    private $modalModelagem = 0;
    private $modalDescricao = 0;
    private $modalCores = 1;
    private $modalTamanhos = 1;
    private $modalEtiqueta = 1;
    private $modalInformativo = 1;
    private $modalBotao = 1;
    private $modalTextoEtiqueta = self::MODAL_ETIQUETA_PADRAO;
    private $modalTextoOferta = self::MODAL_OFERTA_PADRAO;
    private $modalTextoInformativo = self::MODAL_INFORMATIVO_PADRAO;
    private $modalTextoBotao = self::MODAL_BOTAO_PADRAO;
    // Card do catálogo: ligado por padrão só o que o card já mostrava (preço, desconto, selo, cores e tamanhos).
    private $cardPreco = 1;
    private $cardDesconto = 1;
    private $cardSelo = 1;
    private $cardCores = 1;
    private $cardTamanhos = 1;
    private $cardModelagem = 0;
    private $cardSku = 0;
    private $cardDescricao = 0;
    private $cardOferta = 0;
    private $cardSegundaImagem = 0;
    private $cardUltimas = 0;
    private $cardTextoOferta = self::CARD_OFERTA_PADRAO;
    private $cardPosicaoOferta = self::POSICAO_OFERTA_PADRAO;
    private $atualizadoEm;

    /** Retorna o id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Retorna o nome. */
    public function getNome() {
        return $this->nome;
    }

    /** Define o nome. */
    public function setNome($nome) {
        $this->nome = $nome;
        return $this;
    }

    /** Indica se a sigla foi digitada pelo administrador. */
    public function getSiglaPersonalizada() {
        return $this->siglaPersonalizada;
    }

    /** Define se a sigla foi digitada pelo administrador. */
    public function setSiglaPersonalizada($siglaPersonalizada) {
        $this->siglaPersonalizada = $siglaPersonalizada;
        return $this;
    }

    /** Retorna o texto do rodapé. */
    public function getTextoRodape() {
        return $this->textoRodape;
    }

    /** Define o texto do rodapé. */
    public function setTextoRodape($textoRodape) {
        $this->textoRodape = $textoRodape;
        return $this;
    }

    /** Retorna o nome do arquivo da logo. */
    public function getLogo() {
        return $this->logo;
    }

    /** Define o nome do arquivo da logo. */
    public function setLogo($logo) {
        $this->logo = $logo;
        return $this;
    }

    /** Retorna a cor principal da loja (#rrggbb). */
    public function getCorPrincipal() {
        return $this->corPrincipal;
    }

    /** Define a cor principal da loja (#rrggbb). */
    public function setCorPrincipal($corPrincipal) {
        $this->corPrincipal = $corPrincipal;
        return $this;
    }

    /** Retorna a cor de fundo da página. */
    public function getCorPagina() {
        return $this->corPagina;
    }

    /** Define a cor de fundo da página. */
    public function setCorPagina($corPagina) {
        $this->corPagina = $corPagina;
        return $this;
    }

    /** Indica se o fundo da página segue a cor principal. */
    public function getSeguirPagina() {
        return $this->seguirPagina;
    }

    /** Define se o fundo da página segue a cor principal. */
    public function setSeguirPagina($seguirPagina) {
        $this->seguirPagina = $seguirPagina;
        return $this;
    }

    /** Retorna o percentual de branco no fundo da página. */
    public function getPercentualPagina() {
        return $this->percentualPagina;
    }

    /** Define o percentual de branco no fundo da página. */
    public function setPercentualPagina($percentualPagina) {
        $this->percentualPagina = $percentualPagina;
        return $this;
    }

    /** Retorna a cor de fundo de cards e menus. */
    public function getCorCards() {
        return $this->corCards;
    }

    /** Define a cor de fundo de cards e menus. */
    public function setCorCards($corCards) {
        $this->corCards = $corCards;
        return $this;
    }

    /** Indica se o fundo dos cards segue a cor principal. */
    public function getSeguirCards() {
        return $this->seguirCards;
    }

    /** Define se o fundo dos cards segue a cor principal. */
    public function setSeguirCards($seguirCards) {
        $this->seguirCards = $seguirCards;
        return $this;
    }

    /** Retorna o percentual de branco no fundo dos cards. */
    public function getPercentualCards() {
        return $this->percentualCards;
    }

    /** Define o percentual de branco no fundo dos cards. */
    public function setPercentualCards($percentualCards) {
        $this->percentualCards = $percentualCards;
        return $this;
    }

    /**
     * Percentual de 0 a 100; fora da faixa (ou sem número) volta para o padrão informado.
     */
    private function getPercentualSeguro($percentual, $padrao) {
        if (is_numeric($percentual) && (float) $percentual >= self::PERCENTUAL_MINIMO && (float) $percentual <= self::PERCENTUAL_MAXIMO) {
            return (float) $percentual;
        }
        return $padrao;
    }

    /**
     * Cor de um fundo: a cor principal misturada com branco (quando segue a cor principal) ou a cor fixa escolhida.
     */
    private function getCorFundo($cor, $seguir, $percentual, $padrao) {
        if ($this->isLigado($seguir)) {
            return CorUtils::misturarComBranco($this->getCorSegura(), $this->getPercentualSeguro($percentual, $padrao));
        }
        return $this->getFixaSegura($cor);
    }

    /**
     * Cor fixa válida (#rrggbb, minúscula); qualquer outro valor vira branco.
     */
    private function getFixaSegura($cor) {
        if (CorUtils::isHex($cor)) {
            return strtolower($cor);
        }
        return CorUtils::BRANCO;
    }

    /**
     * Fundo da página (e do corpo dos modais).
     */
    public function getCorPaginaFinal() {
        return $this->getCorFundo($this->corPagina, $this->seguirPagina, $this->percentualPagina, self::PERCENTUAL_PAGINA_PADRAO);
    }

    /**
     * Fundo de cards, menus, barra lateral e topo/rodapé dos modais.
     */
    public function getCorCardsFinal() {
        return $this->getCorFundo($this->corCards, $this->seguirCards, $this->percentualCards, self::PERCENTUAL_CARDS_PADRAO);
    }

    /** Retorna a fonte de texto da loja. */
    public function getFonte() {
        return $this->fonte;
    }

    /** Define a fonte de texto da loja. */
    public function setFonte($fonte) {
        $this->fonte = $fonte;
        return $this;
    }

    /** Retorna o tamanho base da fonte em px. */
    public function getTamanhoFonte() {
        return $this->tamanhoFonte;
    }

    /** Define o tamanho base da fonte em px. */
    public function setTamanhoFonte($tamanhoFonte) {
        $this->tamanhoFonte = $tamanhoFonte;
        return $this;
    }

    /** Indica se o filtro "Busca" aparece no catálogo. */
    public function getFiltroBusca() {
        return $this->filtroBusca;
    }

    /** Define se o filtro "Busca" aparece no catálogo. */
    public function setFiltroBusca($filtroBusca) {
        $this->filtroBusca = $filtroBusca;
        return $this;
    }

    /** Indica se o filtro "Tamanho" aparece no catálogo. */
    public function getFiltroTamanho() {
        return $this->filtroTamanho;
    }

    /** Define se o filtro "Tamanho" aparece no catálogo. */
    public function setFiltroTamanho($filtroTamanho) {
        $this->filtroTamanho = $filtroTamanho;
        return $this;
    }

    /** Indica se o filtro "Modelagem" aparece no catálogo. */
    public function getFiltroModelagem() {
        return $this->filtroModelagem;
    }

    /** Define se o filtro "Modelagem" aparece no catálogo. */
    public function setFiltroModelagem($filtroModelagem) {
        $this->filtroModelagem = $filtroModelagem;
        return $this;
    }

    /** Indica se o filtro "Categoria" aparece no catálogo. */
    public function getFiltroCategoria() {
        return $this->filtroCategoria;
    }

    /** Define se o filtro "Categoria" aparece no catálogo. */
    public function setFiltroCategoria($filtroCategoria) {
        $this->filtroCategoria = $filtroCategoria;
        return $this;
    }

    /** Indica se o filtro "Cor" aparece no catálogo. */
    public function getFiltroCor() {
        return $this->filtroCor;
    }

    /** Define se o filtro "Cor" aparece no catálogo. */
    public function setFiltroCor($filtroCor) {
        $this->filtroCor = $filtroCor;
        return $this;
    }

    /** Indica se o filtro "Ordem" aparece no catálogo. */
    public function getFiltroOrdem() {
        return $this->filtroOrdem;
    }

    /** Define se o filtro "Ordem" aparece no catálogo. */
    public function setFiltroOrdem($filtroOrdem) {
        $this->filtroOrdem = $filtroOrdem;
        return $this;
    }

    /** Indica se o filtro "Preco" aparece no catálogo. */
    public function getFiltroPreco() {
        return $this->filtroPreco;
    }

    /** Define se o filtro "Preco" aparece no catálogo. */
    public function setFiltroPreco($filtroPreco) {
        $this->filtroPreco = $filtroPreco;
        return $this;
    }

    /** Retorna o número do WhatsApp da loja. */
    public function getWhatsapp() {
        return $this->whatsapp;
    }

    /** Define o número do WhatsApp da loja. */
    public function setWhatsapp($whatsapp) {
        $this->whatsapp = $whatsapp;
        return $this;
    }

    /** Retorna o @ do Instagram da loja, sem a arroba. */
    public function getInstagram() {
        return $this->instagram;
    }

    /** Define o @ do Instagram da loja, sem a arroba. */
    public function setInstagram($instagram) {
        $this->instagram = $instagram;
        return $this;
    }

    /**
     * Tira espaços e o "@" do início e passa para minúsculas (o Instagram não diferencia); vazio vira null.
     */
    public static function normalizarInstagram($instagram) {
        if (!is_string($instagram)) {
            return null;
        }
        $usuario = strtolower(ltrim(trim($instagram), "@"));
        if ($usuario === "") {
            return null;
        }
        return $usuario;
    }

    /**
     * Usuário do Instagram: só letras, números, ponto e sublinhado, até 30 caracteres.
     */
    public static function isInstagramValido($instagram) {
        return is_string($instagram) && preg_match("/^[a-z0-9._]{1," . self::TAMANHO_INSTAGRAM . "}$/", $instagram) === 1;
    }

    /** Retorna a razão social da loja. */
    public function getRazaoSocial() {
        return $this->razaoSocial;
    }

    /** Define a razão social da loja. */
    public function setRazaoSocial($razaoSocial) {
        $this->razaoSocial = $razaoSocial;
        return $this;
    }

    /** Retorna o CPF ou CNPJ (só dígitos). */
    public function getDocumento() {
        return $this->documento;
    }

    /** Define o CPF ou CNPJ (só dígitos). */
    public function setDocumento($documento) {
        $this->documento = $documento;
        return $this;
    }

    /** Retorna o CEP da loja (8 dígitos). */
    public function getCep() {
        return $this->cep;
    }

    /** Define o CEP da loja (8 dígitos). */
    public function setCep($cep) {
        $this->cep = $cep;
        return $this;
    }

    /** Retorna o logradouro da loja. */
    public function getLogradouro() {
        return $this->logradouro;
    }

    /** Define o logradouro da loja. */
    public function setLogradouro($logradouro) {
        $this->logradouro = $logradouro;
        return $this;
    }

    /** Retorna o número do endereço da loja. */
    public function getNumero() {
        return $this->numero;
    }

    /** Define o número do endereço da loja. */
    public function setNumero($numero) {
        $this->numero = $numero;
        return $this;
    }

    /** Retorna o complemento do endereço da loja. */
    public function getComplemento() {
        return $this->complemento;
    }

    /** Define o complemento do endereço da loja. */
    public function setComplemento($complemento) {
        $this->complemento = $complemento;
        return $this;
    }

    /** Retorna o bairro da loja. */
    public function getBairro() {
        return $this->bairro;
    }

    /** Define o bairro da loja. */
    public function setBairro($bairro) {
        $this->bairro = $bairro;
        return $this;
    }

    /** Retorna a cidade da loja. */
    public function getCidade() {
        return $this->cidade;
    }

    /** Define a cidade da loja. */
    public function setCidade($cidade) {
        $this->cidade = $cidade;
        return $this;
    }

    /** Retorna a UF da loja. */
    public function getUf() {
        return $this->uf;
    }

    /** Define a UF da loja. */
    public function setUf($uf) {
        $this->uf = $uf;
        return $this;
    }

    /** Retorna o e-mail de contato da loja. */
    public function getEmailContato() {
        return $this->emailContato;
    }

    /** Define o e-mail de contato da loja. */
    public function setEmailContato($emailContato) {
        $this->emailContato = $emailContato;
        return $this;
    }

    /** Retorna o telefone de contato da loja (DDI + DDD). */
    public function getTelefoneContato() {
        return $this->telefoneContato;
    }

    /** Define o telefone de contato da loja (DDI + DDD). */
    public function setTelefoneContato($telefoneContato) {
        $this->telefoneContato = $telefoneContato;
        return $this;
    }

    /** Indica se as páginas institucionais aparecem na loja. */
    public function getPaginas() {
        return $this->paginas;
    }

    /** Define se as páginas institucionais aparecem na loja. */
    public function setPaginas($paginas) {
        $this->paginas = $paginas;
        return $this;
    }

    /** Indica se os dados legais aparecem na loja. */
    public function getLegais() {
        return $this->legais;
    }

    /** Define se os dados legais aparecem na loja. */
    public function setLegais($legais) {
        $this->legais = $legais;
        return $this;
    }

    /** Indica se a razão social legal aparece na loja. */
    public function getLegaisRazaoSocial() {
        return $this->legaisRazaoSocial;
    }

    /** Define se a razão social legal aparece na loja. */
    public function setLegaisRazaoSocial($legaisRazaoSocial) {
        $this->legaisRazaoSocial = $legaisRazaoSocial;
        return $this;
    }

    /** Indica se o documento legal aparece na loja. */
    public function getLegaisDocumento() {
        return $this->legaisDocumento;
    }

    /** Define se o documento legal aparece na loja. */
    public function setLegaisDocumento($legaisDocumento) {
        $this->legaisDocumento = $legaisDocumento;
        return $this;
    }

    /** Indica se o endereço legal aparece na loja. */
    public function getLegaisEndereco() {
        return $this->legaisEndereco;
    }

    /** Define se o endereço legal aparece na loja. */
    public function setLegaisEndereco($legaisEndereco) {
        $this->legaisEndereco = $legaisEndereco;
        return $this;
    }

    /** Indica se o e-mail legal aparece na loja. */
    public function getLegaisEmail() {
        return $this->legaisEmail;
    }

    /** Define se o e-mail legal aparece na loja. */
    public function setLegaisEmail($legaisEmail) {
        $this->legaisEmail = $legaisEmail;
        return $this;
    }

    /** Indica se o telefone legal aparece na loja. */
    public function getLegaisTelefone() {
        return $this->legaisTelefone;
    }

    /** Define se o telefone legal aparece na loja. */
    public function setLegaisTelefone($legaisTelefone) {
        $this->legaisTelefone = $legaisTelefone;
        return $this;
    }

    /** Indica se as páginas institucionais estão ligadas na loja. */
    public function isPaginas() {
        return $this->isLigado($this->paginas);
    }

    /**
     * Indica se o item aparece: o liga/desliga geral dos dados legais e o do próprio item precisam estar ligados.
     */
    public function isExibirRazaoSocial() {
        return $this->isLigado($this->legais) && $this->isLigado($this->legaisRazaoSocial);
    }

    /** Indica se o CPF/CNPJ aparece (dados legais e documento ligados). */
    public function isExibirDocumento() {
        return $this->isLigado($this->legais) && $this->isLigado($this->legaisDocumento);
    }

    /** Indica se o endereço legal aparece (dados legais e endereço ligados). */
    public function isExibirEndereco() {
        return $this->isLigado($this->legais) && $this->isLigado($this->legaisEndereco);
    }

    /** Indica se o e-mail de contato aparece (dados legais e e-mail ligados). */
    public function isExibirEmail() {
        return $this->isLigado($this->legais) && $this->isLigado($this->legaisEmail);
    }

    /** Indica se o telefone de contato aparece (dados legais e telefone ligados). */
    public function isExibirTelefone() {
        return $this->isLigado($this->legais) && $this->isLigado($this->legaisTelefone);
    }

    /**
     * Cópia para o público (telas, meta das views, GET /api/loja, e-mails): os dados legais ocultos saem vazios. Nunca é gravada;
     * o painel usa o model completo.
     */
    public function paraPublico() {
        $publica = clone $this;
        if (!$this->isExibirRazaoSocial()) {
            $publica->razaoSocial = null;
        }
        if (!$this->isExibirDocumento()) {
            $publica->documento = null;
        }
        if (!$this->isExibirEndereco()) {
            $publica->cep = null;
            $publica->logradouro = null;
            $publica->numero = null;
            $publica->complemento = null;
            $publica->bairro = null;
            $publica->cidade = null;
            $publica->uf = null;
        }
        if (!$this->isExibirEmail()) {
            $publica->emailContato = null;
        }
        if (!$this->isExibirTelefone()) {
            $publica->telefoneContato = null;
        }
        return $publica;
    }

    /**
     * CPF (000.000.000-00) ou CNPJ (00.000.000/0000-00) formatado; null se não há documento.
     */
    public function getDocumentoFormatado() {
        if (!is_string($this->documento)) {
            return null;
        }
        if (strlen($this->documento) === 11) {
            return preg_replace("/^([0-9]{3})([0-9]{3})([0-9]{3})([0-9]{2})$/", "$1.$2.$3-$4", $this->documento);
        }
        if (strlen($this->documento) === 14) {
            return preg_replace("/^([0-9]{2})([0-9]{3})([0-9]{3})([0-9]{4})([0-9]{2})$/", "$1.$2.$3/$4-$5", $this->documento);
        }
        return null;
    }

    /**
     * Telefone de contato como +55 (47) 99999-9999 (o fixo sai com 4 dígitos antes do hífen); null se não há telefone.
     */
    public function getTelefoneContatoFormatado() {
        if (!is_string($this->telefoneContato)) {
            return null;
        }
        return preg_replace("/^([0-9]{2})([0-9]{2})([0-9]{4,5})([0-9]{4})$/", "+$1 ($2) $3-$4", $this->telefoneContato);
    }

    /**
     * Endereço legal numa linha só ("Rua A, 10 - sala 2, Centro, Indaial/SC - CEP 89130-000"), com só o que está preenchido;
     * null se nada foi informado.
     */
    public function getEnderecoLegal() {
        $partes = [];
        $rua = trim((string) $this->logradouro);
        if ($rua !== "" && trim((string) $this->numero) !== "") {
            $rua .= ", " . trim((string) $this->numero);
        }
        if ($rua !== "" && trim((string) $this->complemento) !== "") {
            $rua .= " - " . trim((string) $this->complemento);
        }
        if ($rua !== "") {
            $partes[] = $rua;
        }
        if (trim((string) $this->bairro) !== "") {
            $partes[] = trim((string) $this->bairro);
        }
        $cidade = trim((string) $this->cidade);
        if ($cidade !== "" && trim((string) $this->uf) !== "") {
            $cidade .= "/" . trim((string) $this->uf);
        }
        if ($cidade !== "") {
            $partes[] = $cidade;
        }
        $endereco = implode(", ", $partes);
        if (is_string($this->cep) && strlen($this->cep) === 8) {
            $cep = "CEP " . substr($this->cep, 0, 5) . "-" . substr($this->cep, 5);
            if ($endereco === "") {
                return $cep;
            }
            return $endereco . " - " . $cep;
        }
        if ($endereco === "") {
            return null;
        }
        return $endereco;
    }

    /** Retorna a frase do botão flutuante do WhatsApp. */
    public function getMensagemFlutuante() {
        return $this->mensagemFlutuante;
    }

    /** Define a frase do botão flutuante do WhatsApp. */
    public function setMensagemFlutuante($mensagemFlutuante) {
        $this->mensagemFlutuante = $mensagemFlutuante;
        return $this;
    }

    /** Retorna a frase do botão do WhatsApp na página do produto. */
    public function getMensagemProduto() {
        return $this->mensagemProduto;
    }

    /** Define a frase do botão do WhatsApp na página do produto. */
    public function setMensagemProduto($mensagemProduto) {
        $this->mensagemProduto = $mensagemProduto;
        return $this;
    }

    /** Indica se o modal do produto mostra o item "Imagens". */
    public function getModalImagens() {
        return $this->modalImagens;
    }

    /** Define se o modal do produto mostra o item "Imagens". */
    public function setModalImagens($modalImagens) {
        $this->modalImagens = $modalImagens;
        return $this;
    }

    /** Indica se o modal do produto mostra o item "Preco". */
    public function getModalPreco() {
        return $this->modalPreco;
    }

    /** Define se o modal do produto mostra o item "Preco". */
    public function setModalPreco($modalPreco) {
        $this->modalPreco = $modalPreco;
        return $this;
    }

    /** Indica se o modal do produto mostra o item "Oferta". */
    public function getModalOferta() {
        return $this->modalOferta;
    }

    /** Define se o modal do produto mostra o item "Oferta". */
    public function setModalOferta($modalOferta) {
        $this->modalOferta = $modalOferta;
        return $this;
    }

    /** Indica se o modal do produto mostra o item "Sku". */
    public function getModalSku() {
        return $this->modalSku;
    }

    /** Define se o modal do produto mostra o item "Sku". */
    public function setModalSku($modalSku) {
        $this->modalSku = $modalSku;
        return $this;
    }

    /** Indica se o modal do produto mostra o item "Modelagem". */
    public function getModalModelagem() {
        return $this->modalModelagem;
    }

    /** Define se o modal do produto mostra o item "Modelagem". */
    public function setModalModelagem($modalModelagem) {
        $this->modalModelagem = $modalModelagem;
        return $this;
    }

    /** Indica se o modal do produto mostra o item "Descricao". */
    public function getModalDescricao() {
        return $this->modalDescricao;
    }

    /** Define se o modal do produto mostra o item "Descricao". */
    public function setModalDescricao($modalDescricao) {
        $this->modalDescricao = $modalDescricao;
        return $this;
    }

    /** Indica se o modal do produto mostra o item "Cores". */
    public function getModalCores() {
        return $this->modalCores;
    }

    /** Define se o modal do produto mostra o item "Cores". */
    public function setModalCores($modalCores) {
        $this->modalCores = $modalCores;
        return $this;
    }

    /** Indica se o modal do produto mostra o item "Tamanhos". */
    public function getModalTamanhos() {
        return $this->modalTamanhos;
    }

    /** Define se o modal do produto mostra o item "Tamanhos". */
    public function setModalTamanhos($modalTamanhos) {
        $this->modalTamanhos = $modalTamanhos;
        return $this;
    }

    /** Indica se o modal do produto mostra o item "Etiqueta". */
    public function getModalEtiqueta() {
        return $this->modalEtiqueta;
    }

    /** Define se o modal do produto mostra o item "Etiqueta". */
    public function setModalEtiqueta($modalEtiqueta) {
        $this->modalEtiqueta = $modalEtiqueta;
        return $this;
    }

    /** Indica se o modal do produto mostra o item "Informativo". */
    public function getModalInformativo() {
        return $this->modalInformativo;
    }

    /** Define se o modal do produto mostra o item "Informativo". */
    public function setModalInformativo($modalInformativo) {
        $this->modalInformativo = $modalInformativo;
        return $this;
    }

    /** Indica se o modal do produto mostra o item "Botao". */
    public function getModalBotao() {
        return $this->modalBotao;
    }

    /** Define se o modal do produto mostra o item "Botao". */
    public function setModalBotao($modalBotao) {
        $this->modalBotao = $modalBotao;
        return $this;
    }

    /** Indica se o modal do produto mostra o item "TextoEtiqueta". */
    public function getModalTextoEtiqueta() {
        return $this->modalTextoEtiqueta;
    }

    /** Define se o modal do produto mostra o item "TextoEtiqueta". */
    public function setModalTextoEtiqueta($modalTextoEtiqueta) {
        $this->modalTextoEtiqueta = $modalTextoEtiqueta;
        return $this;
    }

    /** Indica se o modal do produto mostra o item "TextoOferta". */
    public function getModalTextoOferta() {
        return $this->modalTextoOferta;
    }

    /** Define se o modal do produto mostra o item "TextoOferta". */
    public function setModalTextoOferta($modalTextoOferta) {
        $this->modalTextoOferta = $modalTextoOferta;
        return $this;
    }

    /** Indica se o modal do produto mostra o item "TextoInformativo". */
    public function getModalTextoInformativo() {
        return $this->modalTextoInformativo;
    }

    /** Define se o modal do produto mostra o item "TextoInformativo". */
    public function setModalTextoInformativo($modalTextoInformativo) {
        $this->modalTextoInformativo = $modalTextoInformativo;
        return $this;
    }

    /** Indica se o modal do produto mostra o item "TextoBotao". */
    public function getModalTextoBotao() {
        return $this->modalTextoBotao;
    }

    /** Define se o modal do produto mostra o item "TextoBotao". */
    public function setModalTextoBotao($modalTextoBotao) {
        $this->modalTextoBotao = $modalTextoBotao;
        return $this;
    }

    /** Indica se o card do produto mostra o item "Preco". */
    public function getCardPreco() {
        return $this->cardPreco;
    }

    /** Define se o card do produto mostra o item "Preco". */
    public function setCardPreco($cardPreco) {
        $this->cardPreco = $cardPreco;
        return $this;
    }

    /** Indica se o card do produto mostra o item "Desconto". */
    public function getCardDesconto() {
        return $this->cardDesconto;
    }

    /** Define se o card do produto mostra o item "Desconto". */
    public function setCardDesconto($cardDesconto) {
        $this->cardDesconto = $cardDesconto;
        return $this;
    }

    /** Indica se o card do produto mostra o item "Selo". */
    public function getCardSelo() {
        return $this->cardSelo;
    }

    /** Define se o card do produto mostra o item "Selo". */
    public function setCardSelo($cardSelo) {
        $this->cardSelo = $cardSelo;
        return $this;
    }

    /** Indica se o card do produto mostra o item "Cores". */
    public function getCardCores() {
        return $this->cardCores;
    }

    /** Define se o card do produto mostra o item "Cores". */
    public function setCardCores($cardCores) {
        $this->cardCores = $cardCores;
        return $this;
    }

    /** Indica se o card do produto mostra o item "Tamanhos". */
    public function getCardTamanhos() {
        return $this->cardTamanhos;
    }

    /** Define se o card do produto mostra o item "Tamanhos". */
    public function setCardTamanhos($cardTamanhos) {
        $this->cardTamanhos = $cardTamanhos;
        return $this;
    }

    /** Indica se o card do produto mostra o item "Modelagem". */
    public function getCardModelagem() {
        return $this->cardModelagem;
    }

    /** Define se o card do produto mostra o item "Modelagem". */
    public function setCardModelagem($cardModelagem) {
        $this->cardModelagem = $cardModelagem;
        return $this;
    }

    /** Indica se o card do produto mostra o item "Sku". */
    public function getCardSku() {
        return $this->cardSku;
    }

    /** Define se o card do produto mostra o item "Sku". */
    public function setCardSku($cardSku) {
        $this->cardSku = $cardSku;
        return $this;
    }

    /** Indica se o card do produto mostra o item "Descricao". */
    public function getCardDescricao() {
        return $this->cardDescricao;
    }

    /** Define se o card do produto mostra o item "Descricao". */
    public function setCardDescricao($cardDescricao) {
        $this->cardDescricao = $cardDescricao;
        return $this;
    }

    /** Indica se o card do produto mostra o item "Oferta". */
    public function getCardOferta() {
        return $this->cardOferta;
    }

    /** Define se o card do produto mostra o item "Oferta". */
    public function setCardOferta($cardOferta) {
        $this->cardOferta = $cardOferta;
        return $this;
    }

    /** Indica se o card do produto mostra o item "SegundaImagem". */
    public function getCardSegundaImagem() {
        return $this->cardSegundaImagem;
    }

    /** Define se o card do produto mostra o item "SegundaImagem". */
    public function setCardSegundaImagem($cardSegundaImagem) {
        $this->cardSegundaImagem = $cardSegundaImagem;
        return $this;
    }

    /** Indica se o card do produto mostra o item "Ultimas". */
    public function getCardUltimas() {
        return $this->cardUltimas;
    }

    /** Define se o card do produto mostra o item "Ultimas". */
    public function setCardUltimas($cardUltimas) {
        $this->cardUltimas = $cardUltimas;
        return $this;
    }

    /** Indica se o card do produto mostra o item "TextoOferta". */
    public function getCardTextoOferta() {
        return $this->cardTextoOferta;
    }

    /** Define se o card do produto mostra o item "TextoOferta". */
    public function setCardTextoOferta($cardTextoOferta) {
        $this->cardTextoOferta = $cardTextoOferta;
        return $this;
    }

    /** Indica se o card do produto mostra o item "PosicaoOferta". */
    public function getCardPosicaoOferta() {
        return $this->cardPosicaoOferta;
    }

    /** Define se o card do produto mostra o item "PosicaoOferta". */
    public function setCardPosicaoOferta($cardPosicaoOferta) {
        $this->cardPosicaoOferta = $cardPosicaoOferta;
        return $this;
    }

    /**
     * Indica se a posição é um dos 4 cantos aceitos para o selo de oferta do card.
     */
    public static function isPosicaoOfertaValida($posicao) {
        return is_string($posicao) && in_array($posicao, self::POSICOES_OFERTA, true);
    }

    /**
     * Posição do selo de oferta; qualquer outro valor volta para o canto padrão.
     */
    public function getPosicaoOfertaSegura() {
        if (self::isPosicaoOfertaValida($this->cardPosicaoOferta)) {
            return $this->cardPosicaoOferta;
        }
        return self::POSICAO_OFERTA_PADRAO;
    }

    /**
     * Informações ligadas no card do catálogo, separadas por vírgula ("preco,oferta"), para a meta "loja" do catálogo.
     */
    public function getCardVisivel() {
        $ligados = [];
        foreach (self::CAMPOS_CARD as $campo => $propriedade) {
            if ($this->isLigado($this->$propriedade)) {
                $ligados[] = $campo;
            }
        }
        return implode(",", $ligados);
    }

    /** Retorna a data e hora da última alteração (AAAA-MM-DD HH:MM:SS). */
    public function getAtualizadoEm() {
        return $this->atualizadoEm;
    }

    /** Define a data e hora da última alteração (AAAA-MM-DD HH:MM:SS). */
    public function setAtualizadoEm($atualizadoEm) {
        $this->atualizadoEm = $atualizadoEm;
        return $this;
    }

    /**
     * Endereço público da logo, na pasta de uploads do ambiente, ou null sem logo.
     */
    public function getUrlLogo() {
        if ($this->logo === null || $this->logo === "") {
            return null;
        }
        return Upload::getUrl(self::PASTA_LOGO, $this->logo);
    }

    /**
     * Ícone da aba do navegador: a logo da loja ou, sem logo, a camiseta na cor principal (SVG em data: URI).
     */
    public function getUrlFavicon() {
        $logo = $this->getUrlLogo();
        if ($logo !== null) {
            return $logo;
        }
        return "data:image/svg+xml," . rawurlencode(str_replace("{cor}", $this->getCorSegura(), self::FAVICON_SVG));
    }

    /**
     * Marca usada quando não há logo: a sigla cadastrada ou, sem ela, as duas primeiras letras do nome e um ponto ("In.").
     */
    public function getSigla() {
        if ($this->siglaPersonalizada !== null && $this->siglaPersonalizada !== "") {
            return $this->siglaPersonalizada;
        }
        return mb_substr((string) $this->nome, 0, 2) . ".";
    }

    /**
     * Cor principal válida (#rrggbb); qualquer outro valor volta para a cor padrão.
     */
    public function getCorSegura() {
        if (is_string($this->corPrincipal) && preg_match("/^#[0-9a-fA-F]{6}$/", $this->corPrincipal) === 1) {
            return strtolower($this->corPrincipal);
        }
        return self::COR_PADRAO;
    }

    /**
     * Indica se a fonte está na lista de fontes aceitas.
     */
    public static function isFonteValida($fonte) {
        return is_string($fonte) && isset(self::FONTES[$fonte]);
    }

    /**
     * Fonte da lista; qualquer outro valor volta para a fonte padrão.
     */
    public function getFonteSegura() {
        if (self::isFonteValida($this->fonte)) {
            return $this->fonte;
        }
        return self::FONTE_PADRAO;
    }

    /**
     * Tamanho base da fonte em pixels, dentro da faixa aceita; fora dela volta para o padrão.
     */
    public function getTamanhoFonteSeguro() {
        if (is_numeric($this->tamanhoFonte)) {
            $tamanho = (int) $this->tamanhoFonte;
            if ($tamanho >= self::TAMANHO_FONTE_MINIMO && $tamanho <= self::TAMANHO_FONTE_MAXIMO) {
                return $tamanho;
            }
        }
        return self::TAMANHO_FONTE_PADRAO;
    }

    /**
     * Endereço do Google Fonts da fonte escolhida, ou null se ela já vem instalada no computador.
     */
    public function getUrlFonte() {
        $fonte = $this->getFonteSegura();
        if (!in_array($fonte, self::FONTES_WEB, true)) {
            return null;
        }
        return "https://fonts.googleapis.com/css2?family=" . str_replace(" ", "+", $fonte) . ":wght@400;500;600;700;800&display=swap";
    }

    /**
     * Regra CSS que troca a cor principal, a fonte e o tamanho base da página (variáveis do base.css), escrita pela view
     * antes do primeiro desenho. A fonte vem da lista fixa, então o nome entra no CSS sem risco.
     */
    public function getCss() {
        $cor = $this->getCorSegura();
        $rgb = hexdec(substr($cor, 1, 2)) . ", " . hexdec(substr($cor, 3, 2)) . ", " . hexdec(substr($cor, 5, 2));
        $fonte = $this->getFonteSegura();
        return ":root { --orange-d: " . $cor . "; --orange-rgb: " . $rgb . "; --bg: " . $this->getCorPaginaFinal()
            . "; --surface: " . $this->getCorCardsFinal() . "; --fonte: \"" . $fonte . "\", " . self::FONTES[$fonte] . "; }"
            . " html { font-size: " . $this->getTamanhoFonteSeguro() . "px; }";
    }

    /**
     * Converte as colunas 0/1 dos filtros em booleano; só o valor numérico 1 é verdadeiro.
     */
    private function isLigado($valor) {
        return is_numeric($valor) && (int) $valor === 1;
    }

    /**
     * Filtros visíveis no catálogo, separados por vírgula ("busca,tamanho"), para a meta "loja" das views.
     */
    public function getFiltrosVisiveis() {
        $filtros = [];
        if ($this->isLigado($this->filtroBusca)) {
            $filtros[] = "busca";
        }
        if ($this->isLigado($this->filtroTamanho)) {
            $filtros[] = "tamanho";
        }
        if ($this->isLigado($this->filtroModelagem)) {
            $filtros[] = "modelagem";
        }
        if ($this->isLigado($this->filtroCategoria)) {
            $filtros[] = "categoria";
        }
        if ($this->isLigado($this->filtroCor)) {
            $filtros[] = "cor";
        }
        if ($this->isLigado($this->filtroOrdem)) {
            $filtros[] = "ordem";
        }
        if ($this->isLigado($this->filtroPreco)) {
            $filtros[] = "preco";
        }
        return implode(",", $filtros);
    }

    /**
     * Formato da API: identidade, cores, fonte, filtros, redes, modal* e card* (sim/não de cada informação) e as frases fixas.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "nome" => $this->nome,
            "sigla" => $this->getSigla(),
            "siglaPersonalizada" => $this->siglaPersonalizada,
            "textoRodape" => $this->textoRodape,
            "logo" => $this->getUrlLogo(),
            "corPrincipal" => $this->getCorSegura(),
            "corPagina" => $this->getFixaSegura($this->corPagina),
            "seguirPagina" => $this->isLigado($this->seguirPagina),
            "percentualPagina" => $this->getPercentualSeguro($this->percentualPagina, self::PERCENTUAL_PAGINA_PADRAO),
            "corCards" => $this->getFixaSegura($this->corCards),
            "seguirCards" => $this->isLigado($this->seguirCards),
            "percentualCards" => $this->getPercentualSeguro($this->percentualCards, self::PERCENTUAL_CARDS_PADRAO),
            "fonte" => $this->getFonteSegura(),
            "tamanhoFonte" => $this->getTamanhoFonteSeguro(),
            "filtroBusca" => $this->isLigado($this->filtroBusca),
            "filtroTamanho" => $this->isLigado($this->filtroTamanho),
            "filtroModelagem" => $this->isLigado($this->filtroModelagem),
            "filtroCategoria" => $this->isLigado($this->filtroCategoria),
            "filtroCor" => $this->isLigado($this->filtroCor),
            "filtroOrdem" => $this->isLigado($this->filtroOrdem),
            "filtroPreco" => $this->isLigado($this->filtroPreco),
            "whatsapp" => $this->whatsapp,
            "instagram" => $this->instagram,
            "razaoSocial" => $this->razaoSocial,
            "documento" => $this->documento,
            "documentoFormatado" => $this->getDocumentoFormatado(),
            "cep" => $this->cep,
            "logradouro" => $this->logradouro,
            "numero" => $this->numero,
            "complemento" => $this->complemento,
            "bairro" => $this->bairro,
            "cidade" => $this->cidade,
            "uf" => $this->uf,
            "enderecoLegal" => $this->getEnderecoLegal(),
            "emailContato" => $this->emailContato,
            "telefoneContato" => $this->telefoneContato,
            "telefoneContatoFormatado" => $this->getTelefoneContatoFormatado(),
            "paginas" => $this->isPaginas(),
            "legais" => $this->isLigado($this->legais),
            "legaisRazaoSocial" => $this->isLigado($this->legaisRazaoSocial),
            "legaisDocumento" => $this->isLigado($this->legaisDocumento),
            "legaisEndereco" => $this->isLigado($this->legaisEndereco),
            "legaisEmail" => $this->isLigado($this->legaisEmail),
            "legaisTelefone" => $this->isLigado($this->legaisTelefone),
            "mensagemFlutuante" => $this->mensagemFlutuante,
            "mensagemProduto" => $this->mensagemProduto,
            "modalImagens" => $this->isLigado($this->modalImagens),
            "modalPreco" => $this->isLigado($this->modalPreco),
            "modalOferta" => $this->isLigado($this->modalOferta),
            "modalSku" => $this->isLigado($this->modalSku),
            "modalModelagem" => $this->isLigado($this->modalModelagem),
            "modalDescricao" => $this->isLigado($this->modalDescricao),
            "modalCores" => $this->isLigado($this->modalCores),
            "modalTamanhos" => $this->isLigado($this->modalTamanhos),
            "modalEtiqueta" => $this->isLigado($this->modalEtiqueta),
            "modalInformativo" => $this->isLigado($this->modalInformativo),
            "modalBotao" => $this->isLigado($this->modalBotao),
            "modalTextoEtiqueta" => $this->modalTextoEtiqueta,
            "modalTextoOferta" => $this->modalTextoOferta,
            "modalTextoInformativo" => $this->modalTextoInformativo,
            "modalTextoBotao" => $this->modalTextoBotao,
            "cardPreco" => $this->isLigado($this->cardPreco),
            "cardDesconto" => $this->isLigado($this->cardDesconto),
            "cardSelo" => $this->isLigado($this->cardSelo),
            "cardCores" => $this->isLigado($this->cardCores),
            "cardTamanhos" => $this->isLigado($this->cardTamanhos),
            "cardModelagem" => $this->isLigado($this->cardModelagem),
            "cardSku" => $this->isLigado($this->cardSku),
            "cardDescricao" => $this->isLigado($this->cardDescricao),
            "cardOferta" => $this->isLigado($this->cardOferta),
            "cardSegundaImagem" => $this->isLigado($this->cardSegundaImagem),
            "cardUltimas" => $this->isLigado($this->cardUltimas),
            "cardTextoOferta" => $this->cardTextoOferta,
            "cardPosicaoOferta" => $this->getPosicaoOfertaSegura()
        ];
    }

}
