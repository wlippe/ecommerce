<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\CorUtils;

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
    const PASTA_LOGO = "/public/uploads/logo";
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
    private $filtroCor = 0;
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

    public function getId() {
        return $this->id;
    }

    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    public function getNome() {
        return $this->nome;
    }

    public function setNome($nome) {
        $this->nome = $nome;
        return $this;
    }

    public function getSiglaPersonalizada() {
        return $this->siglaPersonalizada;
    }

    public function setSiglaPersonalizada($siglaPersonalizada) {
        $this->siglaPersonalizada = $siglaPersonalizada;
        return $this;
    }

    public function getTextoRodape() {
        return $this->textoRodape;
    }

    public function setTextoRodape($textoRodape) {
        $this->textoRodape = $textoRodape;
        return $this;
    }

    public function getLogo() {
        return $this->logo;
    }

    public function setLogo($logo) {
        $this->logo = $logo;
        return $this;
    }

    public function getCorPrincipal() {
        return $this->corPrincipal;
    }

    public function setCorPrincipal($corPrincipal) {
        $this->corPrincipal = $corPrincipal;
        return $this;
    }

    public function getCorPagina() {
        return $this->corPagina;
    }

    public function setCorPagina($corPagina) {
        $this->corPagina = $corPagina;
        return $this;
    }

    public function getSeguirPagina() {
        return $this->seguirPagina;
    }

    public function setSeguirPagina($seguirPagina) {
        $this->seguirPagina = $seguirPagina;
        return $this;
    }

    public function getPercentualPagina() {
        return $this->percentualPagina;
    }

    public function setPercentualPagina($percentualPagina) {
        $this->percentualPagina = $percentualPagina;
        return $this;
    }

    public function getCorCards() {
        return $this->corCards;
    }

    public function setCorCards($corCards) {
        $this->corCards = $corCards;
        return $this;
    }

    public function getSeguirCards() {
        return $this->seguirCards;
    }

    public function setSeguirCards($seguirCards) {
        $this->seguirCards = $seguirCards;
        return $this;
    }

    public function getPercentualCards() {
        return $this->percentualCards;
    }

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

    public function getFonte() {
        return $this->fonte;
    }

    public function setFonte($fonte) {
        $this->fonte = $fonte;
        return $this;
    }

    public function getTamanhoFonte() {
        return $this->tamanhoFonte;
    }

    public function setTamanhoFonte($tamanhoFonte) {
        $this->tamanhoFonte = $tamanhoFonte;
        return $this;
    }

    public function getFiltroBusca() {
        return $this->filtroBusca;
    }

    public function setFiltroBusca($filtroBusca) {
        $this->filtroBusca = $filtroBusca;
        return $this;
    }

    public function getFiltroTamanho() {
        return $this->filtroTamanho;
    }

    public function setFiltroTamanho($filtroTamanho) {
        $this->filtroTamanho = $filtroTamanho;
        return $this;
    }

    public function getFiltroModelagem() {
        return $this->filtroModelagem;
    }

    public function setFiltroModelagem($filtroModelagem) {
        $this->filtroModelagem = $filtroModelagem;
        return $this;
    }

    public function getFiltroCor() {
        return $this->filtroCor;
    }

    public function setFiltroCor($filtroCor) {
        $this->filtroCor = $filtroCor;
        return $this;
    }

    public function getWhatsapp() {
        return $this->whatsapp;
    }

    public function setWhatsapp($whatsapp) {
        $this->whatsapp = $whatsapp;
        return $this;
    }

    public function getInstagram() {
        return $this->instagram;
    }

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

    public function getRazaoSocial() {
        return $this->razaoSocial;
    }

    public function setRazaoSocial($razaoSocial) {
        $this->razaoSocial = $razaoSocial;
        return $this;
    }

    public function getDocumento() {
        return $this->documento;
    }

    public function setDocumento($documento) {
        $this->documento = $documento;
        return $this;
    }

    public function getCep() {
        return $this->cep;
    }

    public function setCep($cep) {
        $this->cep = $cep;
        return $this;
    }

    public function getLogradouro() {
        return $this->logradouro;
    }

    public function setLogradouro($logradouro) {
        $this->logradouro = $logradouro;
        return $this;
    }

    public function getNumero() {
        return $this->numero;
    }

    public function setNumero($numero) {
        $this->numero = $numero;
        return $this;
    }

    public function getComplemento() {
        return $this->complemento;
    }

    public function setComplemento($complemento) {
        $this->complemento = $complemento;
        return $this;
    }

    public function getBairro() {
        return $this->bairro;
    }

    public function setBairro($bairro) {
        $this->bairro = $bairro;
        return $this;
    }

    public function getCidade() {
        return $this->cidade;
    }

    public function setCidade($cidade) {
        $this->cidade = $cidade;
        return $this;
    }

    public function getUf() {
        return $this->uf;
    }

    public function setUf($uf) {
        $this->uf = $uf;
        return $this;
    }

    public function getEmailContato() {
        return $this->emailContato;
    }

    public function setEmailContato($emailContato) {
        $this->emailContato = $emailContato;
        return $this;
    }

    public function getTelefoneContato() {
        return $this->telefoneContato;
    }

    public function setTelefoneContato($telefoneContato) {
        $this->telefoneContato = $telefoneContato;
        return $this;
    }

    public function getPaginas() {
        return $this->paginas;
    }

    public function setPaginas($paginas) {
        $this->paginas = $paginas;
        return $this;
    }

    public function getLegais() {
        return $this->legais;
    }

    public function setLegais($legais) {
        $this->legais = $legais;
        return $this;
    }

    public function getLegaisRazaoSocial() {
        return $this->legaisRazaoSocial;
    }

    public function setLegaisRazaoSocial($legaisRazaoSocial) {
        $this->legaisRazaoSocial = $legaisRazaoSocial;
        return $this;
    }

    public function getLegaisDocumento() {
        return $this->legaisDocumento;
    }

    public function setLegaisDocumento($legaisDocumento) {
        $this->legaisDocumento = $legaisDocumento;
        return $this;
    }

    public function getLegaisEndereco() {
        return $this->legaisEndereco;
    }

    public function setLegaisEndereco($legaisEndereco) {
        $this->legaisEndereco = $legaisEndereco;
        return $this;
    }

    public function getLegaisEmail() {
        return $this->legaisEmail;
    }

    public function setLegaisEmail($legaisEmail) {
        $this->legaisEmail = $legaisEmail;
        return $this;
    }

    public function getLegaisTelefone() {
        return $this->legaisTelefone;
    }

    public function setLegaisTelefone($legaisTelefone) {
        $this->legaisTelefone = $legaisTelefone;
        return $this;
    }

    public function isPaginas() {
        return $this->isLigado($this->paginas);
    }

    /**
     * Indica se o item aparece: o liga/desliga geral dos dados legais e o do próprio item precisam estar ligados.
     */
    public function isExibirRazaoSocial() {
        return $this->isLigado($this->legais) && $this->isLigado($this->legaisRazaoSocial);
    }

    public function isExibirDocumento() {
        return $this->isLigado($this->legais) && $this->isLigado($this->legaisDocumento);
    }

    public function isExibirEndereco() {
        return $this->isLigado($this->legais) && $this->isLigado($this->legaisEndereco);
    }

    public function isExibirEmail() {
        return $this->isLigado($this->legais) && $this->isLigado($this->legaisEmail);
    }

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

    public function getMensagemFlutuante() {
        return $this->mensagemFlutuante;
    }

    public function setMensagemFlutuante($mensagemFlutuante) {
        $this->mensagemFlutuante = $mensagemFlutuante;
        return $this;
    }

    public function getMensagemProduto() {
        return $this->mensagemProduto;
    }

    public function setMensagemProduto($mensagemProduto) {
        $this->mensagemProduto = $mensagemProduto;
        return $this;
    }

    public function getModalImagens() {
        return $this->modalImagens;
    }

    public function setModalImagens($modalImagens) {
        $this->modalImagens = $modalImagens;
        return $this;
    }

    public function getModalPreco() {
        return $this->modalPreco;
    }

    public function setModalPreco($modalPreco) {
        $this->modalPreco = $modalPreco;
        return $this;
    }

    public function getModalOferta() {
        return $this->modalOferta;
    }

    public function setModalOferta($modalOferta) {
        $this->modalOferta = $modalOferta;
        return $this;
    }

    public function getModalSku() {
        return $this->modalSku;
    }

    public function setModalSku($modalSku) {
        $this->modalSku = $modalSku;
        return $this;
    }

    public function getModalModelagem() {
        return $this->modalModelagem;
    }

    public function setModalModelagem($modalModelagem) {
        $this->modalModelagem = $modalModelagem;
        return $this;
    }

    public function getModalDescricao() {
        return $this->modalDescricao;
    }

    public function setModalDescricao($modalDescricao) {
        $this->modalDescricao = $modalDescricao;
        return $this;
    }

    public function getModalCores() {
        return $this->modalCores;
    }

    public function setModalCores($modalCores) {
        $this->modalCores = $modalCores;
        return $this;
    }

    public function getModalTamanhos() {
        return $this->modalTamanhos;
    }

    public function setModalTamanhos($modalTamanhos) {
        $this->modalTamanhos = $modalTamanhos;
        return $this;
    }

    public function getModalEtiqueta() {
        return $this->modalEtiqueta;
    }

    public function setModalEtiqueta($modalEtiqueta) {
        $this->modalEtiqueta = $modalEtiqueta;
        return $this;
    }

    public function getModalInformativo() {
        return $this->modalInformativo;
    }

    public function setModalInformativo($modalInformativo) {
        $this->modalInformativo = $modalInformativo;
        return $this;
    }

    public function getModalBotao() {
        return $this->modalBotao;
    }

    public function setModalBotao($modalBotao) {
        $this->modalBotao = $modalBotao;
        return $this;
    }

    public function getModalTextoEtiqueta() {
        return $this->modalTextoEtiqueta;
    }

    public function setModalTextoEtiqueta($modalTextoEtiqueta) {
        $this->modalTextoEtiqueta = $modalTextoEtiqueta;
        return $this;
    }

    public function getModalTextoOferta() {
        return $this->modalTextoOferta;
    }

    public function setModalTextoOferta($modalTextoOferta) {
        $this->modalTextoOferta = $modalTextoOferta;
        return $this;
    }

    public function getModalTextoInformativo() {
        return $this->modalTextoInformativo;
    }

    public function setModalTextoInformativo($modalTextoInformativo) {
        $this->modalTextoInformativo = $modalTextoInformativo;
        return $this;
    }

    public function getModalTextoBotao() {
        return $this->modalTextoBotao;
    }

    public function setModalTextoBotao($modalTextoBotao) {
        $this->modalTextoBotao = $modalTextoBotao;
        return $this;
    }

    public function getCardPreco() {
        return $this->cardPreco;
    }

    public function setCardPreco($cardPreco) {
        $this->cardPreco = $cardPreco;
        return $this;
    }

    public function getCardDesconto() {
        return $this->cardDesconto;
    }

    public function setCardDesconto($cardDesconto) {
        $this->cardDesconto = $cardDesconto;
        return $this;
    }

    public function getCardSelo() {
        return $this->cardSelo;
    }

    public function setCardSelo($cardSelo) {
        $this->cardSelo = $cardSelo;
        return $this;
    }

    public function getCardCores() {
        return $this->cardCores;
    }

    public function setCardCores($cardCores) {
        $this->cardCores = $cardCores;
        return $this;
    }

    public function getCardTamanhos() {
        return $this->cardTamanhos;
    }

    public function setCardTamanhos($cardTamanhos) {
        $this->cardTamanhos = $cardTamanhos;
        return $this;
    }

    public function getCardModelagem() {
        return $this->cardModelagem;
    }

    public function setCardModelagem($cardModelagem) {
        $this->cardModelagem = $cardModelagem;
        return $this;
    }

    public function getCardSku() {
        return $this->cardSku;
    }

    public function setCardSku($cardSku) {
        $this->cardSku = $cardSku;
        return $this;
    }

    public function getCardDescricao() {
        return $this->cardDescricao;
    }

    public function setCardDescricao($cardDescricao) {
        $this->cardDescricao = $cardDescricao;
        return $this;
    }

    public function getCardOferta() {
        return $this->cardOferta;
    }

    public function setCardOferta($cardOferta) {
        $this->cardOferta = $cardOferta;
        return $this;
    }

    public function getCardSegundaImagem() {
        return $this->cardSegundaImagem;
    }

    public function setCardSegundaImagem($cardSegundaImagem) {
        $this->cardSegundaImagem = $cardSegundaImagem;
        return $this;
    }

    public function getCardUltimas() {
        return $this->cardUltimas;
    }

    public function setCardUltimas($cardUltimas) {
        $this->cardUltimas = $cardUltimas;
        return $this;
    }

    public function getCardTextoOferta() {
        return $this->cardTextoOferta;
    }

    public function setCardTextoOferta($cardTextoOferta) {
        $this->cardTextoOferta = $cardTextoOferta;
        return $this;
    }

    public function getCardPosicaoOferta() {
        return $this->cardPosicaoOferta;
    }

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

    public function getAtualizadoEm() {
        return $this->atualizadoEm;
    }

    public function setAtualizadoEm($atualizadoEm) {
        $this->atualizadoEm = $atualizadoEm;
        return $this;
    }

    /**
     * Endereço público da logo ("/public/uploads/logo/<arquivo>"), ou null sem logo.
     */
    public function getUrlLogo() {
        if ($this->logo === null || $this->logo === "") {
            return null;
        }
        return self::PASTA_LOGO . "/" . basename($this->logo);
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
        if ($this->isLigado($this->filtroCor)) {
            $filtros[] = "cor";
        }
        return implode(",", $filtros);
    }

    /**
     * Formato da API: {id, nome, sigla (a exibida), siglaPersonalizada (a cadastrada ou null), textoRodape, logo (endereço ou null), corPrincipal, cor/seguir/percentual da Pagina e da Cards (fundos), fonte, tamanhoFonte (px), filtroBusca, filtroTamanho,
     * filtroModelagem, filtroCor, whatsapp (só dígitos ou null), instagram (usuário sem "@" ou null), mensagemFlutuante, mensagemProduto, modal* (sim/não de cada
     * informação do modal do produto), modalTexto* (frases fixas do modal), card* (sim/não de cada informação do card do
     * catálogo), cardTextoOferta e cardPosicaoOferta (canto do selo de oferta)}.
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
            "filtroCor" => $this->isLigado($this->filtroCor),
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
