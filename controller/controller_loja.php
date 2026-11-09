<?php

namespace Controller;

use Model\ModelLoja;
use Model\ModelPedido;
use Model\ModelTransportadora;
use Persistencia\PersistenciaLoja;
use Utils\Sanitizacao;
use Utils\Upload;
use Utils\Validate;

use const DIR_ROOT;

/**
 * API dos dados da loja (nome, texto do rodapé, logo, cor principal, filtros, WhatsApp, dados legais e modal do produto): leitura pública
 * e edição pelo administrador.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ControllerLoja extends ControllerPadrao {

    /**
     * GET público: os dados da loja (nome e cor padrão se ainda não foram cadastrados), sem os dados legais ocultos.
     */
    public function obter() {
        $persistencia = new PersistenciaLoja();
        $this->responderSucesso($persistencia->getPublicaOuPadrao());
    }

    /**
     * GET do painel: os dados completos da loja, inclusive os dados legais ocultos (o painel precisa deles para editar).
     */
    public function obterCompleta() {
        $persistencia = new PersistenciaLoja();
        $this->responderSucesso($persistencia->getAtualOuPadrao());
    }

    /**
     * POST (ativo: sim/não): liga ou desliga todas as páginas institucionais de uma vez (some do rodapé; as telas respondem 404).
     * Cada página mantém o próprio liga/desliga. Cria o registro se não existe.
     */
    public function salvarPaginas() {
        $validate = new Validate();
        $paginas = $this->getLigado("ativo", $validate);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaLoja();
        $loja = $persistencia->getAtual();
        if ($loja === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        $novo = $loja === null;
        if ($novo) {
            $loja = new ModelLoja();
        }
        $loja->setPaginas($paginas);

        if ($novo) {
            $gravou = $persistencia->insere($loja) !== null;
        } else {
            $gravou = $persistencia->altera($loja);
        }
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($loja);
    }

    /**
     * POST multipart (nome, sigla?, textoRodape, cor_principal, cor_/seguir_/percentual_ da pagina e da cards (fundos),
     * fonte, tamanho_fonte, logo? arquivo, remover_logo?): grava a loja;
     * cria o registro se não existe. A fonte precisa ser uma das ModelLoja::FONTES.
     * A logo antiga só é apagada depois de gravar; se a gravação falhar, a nova é apagada.
     */
    public function salvar() {
        $nome = $this->getTexto("nome");
        $sigla = $this->getTexto("sigla");
        $textoRodape = $this->getTexto("texto_rodape");
        $cor = $this->getTexto("cor_principal");
        $corPagina = $this->getTexto("cor_pagina");
        $percentualPagina = $this->getDecimal("percentual_pagina");
        $corCards = $this->getTexto("cor_cards");
        $percentualCards = $this->getDecimal("percentual_cards");
        $fonte = $this->getTexto("fonte");
        $tamanhoFonte = $this->getInteiro("tamanho_fonte");
        $removerLogo = $this->getBooleano("remover_logo") === true;
        $arquivos = $this->getRequest()->getArquivos("logo");

        $validate = new Validate();
        $validate->required("nome", $nome)->max("nome", $nome, ModelLoja::TAMANHO_NOME);
        $validate->max("sigla", $sigla, ModelLoja::TAMANHO_SIGLA);
        $validate->max("texto_rodape", $textoRodape, ModelLoja::TAMANHO_TEXTO_RODAPE);
        $validate->required("cor_principal", $cor)->hexadecimal("cor_principal", $cor);
        $seguirPagina = $this->getLigado("seguir_pagina", $validate);
        $seguirCards = $this->getLigado("seguir_cards", $validate);
        $validate->required("cor_pagina", $corPagina)->hexadecimal("cor_pagina", $corPagina);
        $validate->required("cor_cards", $corCards)->hexadecimal("cor_cards", $corCards);
        $validate->required("percentual_pagina", $percentualPagina)
            ->minValor("percentual_pagina", $percentualPagina, ModelLoja::PERCENTUAL_MINIMO)
            ->maxValor("percentual_pagina", $percentualPagina, ModelLoja::PERCENTUAL_MAXIMO);
        $validate->required("percentual_cards", $percentualCards)
            ->minValor("percentual_cards", $percentualCards, ModelLoja::PERCENTUAL_MINIMO)
            ->maxValor("percentual_cards", $percentualCards, ModelLoja::PERCENTUAL_MAXIMO);
        $validate->required("fonte", $fonte);
        if ($fonte !== null && !ModelLoja::isFonteValida($fonte)) {
            $validate->addError("fonte", "Selecione uma das fontes da lista.");
        }
        $validate->required("tamanho_fonte", $tamanhoFonte)
            ->minValor("tamanho_fonte", $tamanhoFonte, ModelLoja::TAMANHO_FONTE_MINIMO)
            ->maxValor("tamanho_fonte", $tamanhoFonte, ModelLoja::TAMANHO_FONTE_MAXIMO);
        if (count($arquivos) > 1) {
            $validate->addError("logo", "Envie uma imagem só para a logo.");
        } else if (count($arquivos) === 1) {
            Upload::validarImagem($arquivos[0], $validate, "logo");
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaLoja();
        $loja = $persistencia->getAtual();
        if ($loja === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        $novo = $loja === null;
        if ($novo) {
            $loja = new ModelLoja();
        }
        $logoAntiga = $loja->getLogo();
        $logoNova = null;
        if (count($arquivos) === 1) {
            $logoNova = Upload::salvarImagem($arquivos[0], $this->getDiretorioLogo());
            if ($logoNova === null) {
                $this->responderErroInterno();
                return;
            }
            $loja->setLogo($logoNova);
        } else if ($removerLogo) {
            $loja->setLogo(null);
        }
        $loja->setNome($nome);
        $loja->setSiglaPersonalizada($sigla);
        $loja->setTextoRodape($textoRodape);
        $loja->setCorPrincipal(strtolower($cor));
        $loja->setCorPagina(strtolower($corPagina));
        $loja->setSeguirPagina($seguirPagina);
        $loja->setPercentualPagina(round($percentualPagina, 1));
        $loja->setCorCards(strtolower($corCards));
        $loja->setSeguirCards($seguirCards);
        $loja->setPercentualCards(round($percentualCards, 1));
        $loja->setFonte($fonte);
        $loja->setTamanhoFonte($tamanhoFonte);

        if ($novo) {
            $gravou = $persistencia->insere($loja) !== null;
        } else {
            $gravou = $persistencia->altera($loja);
        }
        if (!$gravou) {
            if ($logoNova !== null) {
                Upload::remover($this->getDiretorioLogo(), $logoNova);
            }
            $this->responderErroInterno();
            return;
        }
        if ($logoAntiga !== null && $logoAntiga !== $loja->getLogo()) {
            Upload::remover($this->getDiretorioLogo(), $logoAntiga);
        }
        $this->responderSucesso($loja);
    }

    /**
     * POST (busca, tamanho, modelagem, cor: sim/não): quais filtros aparecem no catálogo; cria o registro se não existe.
     */
    public function salvarFiltros() {
        $validate = new Validate();
        $busca = $this->getLigado("busca", $validate);
        $tamanho = $this->getLigado("tamanho", $validate);
        $modelagem = $this->getLigado("modelagem", $validate);
        $cor = $this->getLigado("cor", $validate);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaLoja();
        $loja = $persistencia->getAtual();
        if ($loja === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        $novo = $loja === null;
        if ($novo) {
            $loja = new ModelLoja();
        }
        $loja->setFiltroBusca($busca);
        $loja->setFiltroTamanho($tamanho);
        $loja->setFiltroModelagem($modelagem);
        $loja->setFiltroCor($cor);

        if ($novo) {
            $gravou = $persistencia->insere($loja) !== null;
        } else {
            $gravou = $persistencia->altera($loja);
        }
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($loja);
    }

    /**
     * POST (whatsapp, instagram, mensagem_flutuante, mensagem_produto): redes sociais da loja. Número do WhatsApp (opcional,
     * máscara ignorada), @ do Instagram (opcional, o "@" é ignorado), frase do botão flutuante e mensagem do botão do modal
     * do produto, com as variáveis {produto}, {cor}, {tamanho} e {modelagem}.
     */
    public function salvarRedes() {
        $whatsapp = Sanitizacao::digitos($this->getTexto("whatsapp"));
        $instagram = ModelLoja::normalizarInstagram($this->getTexto("instagram"));
        $mensagemFlutuante = $this->getTexto("mensagem_flutuante");
        $mensagemProduto = $this->getTexto("mensagem_produto");

        $validate = new Validate();
        $validate->telefone("whatsapp", $whatsapp);
        if ($instagram !== null && !ModelLoja::isInstagramValido($instagram)) {
            $validate->addError("instagram", "Informe o @ do Instagram só com letras, números, ponto e sublinhado (até " . ModelLoja::TAMANHO_INSTAGRAM . " caracteres).");
        }
        $validate->required("mensagem_flutuante", $mensagemFlutuante)->max("mensagem_flutuante", $mensagemFlutuante, ModelLoja::TAMANHO_MENSAGEM);
        $validate->required("mensagem_produto", $mensagemProduto)->max("mensagem_produto", $mensagemProduto, ModelLoja::TAMANHO_MENSAGEM);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaLoja();
        $loja = $persistencia->getAtual();
        if ($loja === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        $novo = $loja === null;
        if ($novo) {
            $loja = new ModelLoja();
        }
        $loja->setWhatsapp($whatsapp);
        $loja->setInstagram($instagram);
        $loja->setMensagemFlutuante($mensagemFlutuante);
        $loja->setMensagemProduto($mensagemProduto);

        if ($novo) {
            $gravou = $persistencia->insere($loja) !== null;
        } else {
            $gravou = $persistencia->altera($loja);
        }
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($loja);
    }

    /**
     * POST (razao_social, documento, cep, logradouro, numero, complemento, bairro, cidade, uf, email_contato, telefone_contato):
     * legais, legais_razao_social, legais_documento, legais_endereco, legais_email, legais_telefone: sim/não de exibição (o geral e cada
     * item; ocultar não apaga o dado), dados legais da loja, todos opcionais. documento é o CPF ou o CNPJ (só dígitos, conferido pelo tipo) e exige a razão social;
     * o telefone vem com DDI e DDD. Cria o registro se não existe.
     */
    public function salvarLegais() {
        $razaoSocial = $this->getTexto("razao_social");
        $documento = Sanitizacao::digitos($this->getTexto("documento"));
        $cep = Sanitizacao::digitos($this->getTexto("cep"));
        $logradouro = $this->getTexto("logradouro");
        $numero = $this->getTexto("numero");
        $complemento = $this->getTexto("complemento");
        $bairro = $this->getTexto("bairro");
        $cidade = $this->getTexto("cidade");
        $uf = $this->getTexto("uf");
        if ($uf !== null) {
            $uf = strtoupper($uf);
        }
        $emailContato = $this->getTexto("email_contato");
        $telefoneContato = Sanitizacao::digitos($this->getTexto("telefone_contato"));

        $validate = new Validate();
        $legais = $this->getLigado("legais", $validate);
        $legaisRazaoSocial = $this->getLigado("legais_razao_social", $validate);
        $legaisDocumento = $this->getLigado("legais_documento", $validate);
        $legaisEndereco = $this->getLigado("legais_endereco", $validate);
        $legaisEmail = $this->getLigado("legais_email", $validate);
        $legaisTelefone = $this->getLigado("legais_telefone", $validate);
        $validate->max("razao_social", $razaoSocial, ModelLoja::TAMANHO_RAZAO_SOCIAL);
        $validate->documento("documento", $documento);
        if ($documento !== null) {
            $validate->required("razao_social", $razaoSocial);
        }
        if ($cep !== null && !ModelTransportadora::isCepValido($cep)) {
            $validate->addError("cep", "Informe um CEP válido, com 8 números.");
        }
        $validate->max("logradouro", $logradouro, ModelPedido::TAMANHO_LOGRADOURO);
        $validate->max("numero", $numero, ModelPedido::TAMANHO_NUMERO);
        $validate->max("complemento", $complemento, ModelPedido::TAMANHO_COMPLEMENTO);
        $validate->max("bairro", $bairro, ModelPedido::TAMANHO_BAIRRO);
        $validate->max("cidade", $cidade, ModelPedido::TAMANHO_CIDADE);
        if ($uf !== null && !ModelPedido::isUfValida($uf)) {
            $validate->addError("uf", "Selecione um estado (UF) válido.");
        }
        $validate->email("email_contato", $emailContato)->max("email_contato", $emailContato, ModelLoja::TAMANHO_EMAIL_CONTATO);
        $validate->telefone("telefone_contato", $telefoneContato);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaLoja();
        $loja = $persistencia->getAtual();
        if ($loja === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        $novo = $loja === null;
        if ($novo) {
            $loja = new ModelLoja();
        }
        $loja->setRazaoSocial($razaoSocial);
        $loja->setDocumento($documento);
        $loja->setCep($cep);
        $loja->setLogradouro($logradouro);
        $loja->setNumero($numero);
        $loja->setComplemento($complemento);
        $loja->setBairro($bairro);
        $loja->setCidade($cidade);
        $loja->setUf($uf);
        $loja->setEmailContato($emailContato);
        $loja->setTelefoneContato($telefoneContato);
        $loja->setLegais($legais);
        $loja->setLegaisRazaoSocial($legaisRazaoSocial);
        $loja->setLegaisDocumento($legaisDocumento);
        $loja->setLegaisEndereco($legaisEndereco);
        $loja->setLegaisEmail($legaisEmail);
        $loja->setLegaisTelefone($legaisTelefone);

        if ($novo) {
            $gravou = $persistencia->insere($loja) !== null;
        } else {
            $gravou = $persistencia->altera($loja);
        }
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($loja);
    }

    /**
     * POST (preco, oferta, cores, tamanhos, modelagem, sku, descricao, desconto, selo, segunda_imagem, ultimas: sim/não;
     * texto_oferta; posicao_oferta, um dos 4 cantos da imagem): o que o card do produto mostra no catálogo; cria o registro
     * se não existe.
     */
    public function salvarCard() {
        $validate = new Validate();
        $cardPreco = $this->getLigado("preco", $validate);
        $cardDesconto = $this->getLigado("desconto", $validate);
        $cardSelo = $this->getLigado("selo", $validate);
        $cardCores = $this->getLigado("cores", $validate);
        $cardTamanhos = $this->getLigado("tamanhos", $validate);
        $cardModelagem = $this->getLigado("modelagem", $validate);
        $cardSku = $this->getLigado("sku", $validate);
        $cardDescricao = $this->getLigado("descricao", $validate);
        $cardOferta = $this->getLigado("oferta", $validate);
        $cardSegundaImagem = $this->getLigado("segunda_imagem", $validate);
        $cardUltimas = $this->getLigado("ultimas", $validate);
        $cardTextoOferta = $this->getTexto("texto_oferta");
        $cardPosicaoOferta = $this->getTexto("posicao_oferta");
        $validate->required("texto_oferta", $cardTextoOferta)->max("texto_oferta", $cardTextoOferta, ModelLoja::TAMANHO_CARD_OFERTA);
        if (!ModelLoja::isPosicaoOfertaValida($cardPosicaoOferta)) {
            $validate->addError("posicao_oferta", "Escolha um dos quatro cantos para o selo de oferta.");
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaLoja();
        $loja = $persistencia->getAtual();
        if ($loja === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        $novo = $loja === null;
        if ($novo) {
            $loja = new ModelLoja();
        }
        $loja->setCardPreco($cardPreco);
        $loja->setCardDesconto($cardDesconto);
        $loja->setCardSelo($cardSelo);
        $loja->setCardCores($cardCores);
        $loja->setCardTamanhos($cardTamanhos);
        $loja->setCardModelagem($cardModelagem);
        $loja->setCardSku($cardSku);
        $loja->setCardDescricao($cardDescricao);
        $loja->setCardOferta($cardOferta);
        $loja->setCardSegundaImagem($cardSegundaImagem);
        $loja->setCardUltimas($cardUltimas);
        $loja->setCardTextoOferta($cardTextoOferta);
        $loja->setCardPosicaoOferta($cardPosicaoOferta);

        if ($novo) {
            $gravou = $persistencia->insere($loja) !== null;
        } else {
            $gravou = $persistencia->altera($loja);
        }
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($loja);
    }

    /**
     * POST (imagens, preco, oferta, sku, modelagem, descricao, cores, tamanhos, etiqueta, informativo, botao: sim/não;
     * texto_etiqueta, texto_oferta, texto_informativo, texto_botao): o que o modal do produto mostra; cria o registro se não existe.
     * A mensagem do botão do WhatsApp fica em salvarRedes.
     */
    public function salvarModal() {
        $validate = new Validate();
        $modalImagens = $this->getLigado("imagens", $validate);
        $modalPreco = $this->getLigado("preco", $validate);
        $modalOferta = $this->getLigado("oferta", $validate);
        $modalSku = $this->getLigado("sku", $validate);
        $modalModelagem = $this->getLigado("modelagem", $validate);
        $modalDescricao = $this->getLigado("descricao", $validate);
        $modalCores = $this->getLigado("cores", $validate);
        $modalTamanhos = $this->getLigado("tamanhos", $validate);
        $modalEtiqueta = $this->getLigado("etiqueta", $validate);
        $modalInformativo = $this->getLigado("informativo", $validate);
        $modalBotao = $this->getLigado("botao", $validate);
        $modalTextoEtiqueta = $this->getTexto("texto_etiqueta");
        $modalTextoOferta = $this->getTexto("texto_oferta");
        $modalTextoInformativo = $this->getTexto("texto_informativo");
        $modalTextoBotao = $this->getTexto("texto_botao");
        $validate->required("texto_etiqueta", $modalTextoEtiqueta)->max("texto_etiqueta", $modalTextoEtiqueta, ModelLoja::TAMANHO_MODAL_ETIQUETA);
        $validate->required("texto_oferta", $modalTextoOferta)->max("texto_oferta", $modalTextoOferta, ModelLoja::TAMANHO_MODAL_OFERTA);
        $validate->required("texto_informativo", $modalTextoInformativo)->max("texto_informativo", $modalTextoInformativo, ModelLoja::TAMANHO_MODAL_INFORMATIVO);
        $validate->required("texto_botao", $modalTextoBotao)->max("texto_botao", $modalTextoBotao, ModelLoja::TAMANHO_MODAL_BOTAO);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaLoja();
        $loja = $persistencia->getAtual();
        if ($loja === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        $novo = $loja === null;
        if ($novo) {
            $loja = new ModelLoja();
        }
        $loja->setModalImagens($modalImagens);
        $loja->setModalPreco($modalPreco);
        $loja->setModalOferta($modalOferta);
        $loja->setModalSku($modalSku);
        $loja->setModalModelagem($modalModelagem);
        $loja->setModalDescricao($modalDescricao);
        $loja->setModalCores($modalCores);
        $loja->setModalTamanhos($modalTamanhos);
        $loja->setModalEtiqueta($modalEtiqueta);
        $loja->setModalInformativo($modalInformativo);
        $loja->setModalBotao($modalBotao);
        $loja->setModalTextoEtiqueta($modalTextoEtiqueta);
        $loja->setModalTextoOferta($modalTextoOferta);
        $loja->setModalTextoInformativo($modalTextoInformativo);
        $loja->setModalTextoBotao($modalTextoBotao);

        if ($novo) {
            $gravou = $persistencia->insere($loja) !== null;
        } else {
            $gravou = $persistencia->altera($loja);
        }
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($loja);
    }

    /**
     * Lê uma opção sim/não como 1 ou 0 para a coluna; ausente ou inválida vira erro no Validate.
     */
    private function getLigado($nome, $validate) {
        $valor = $this->getBooleano($nome);
        if ($valor === null) {
            $validate->addError($nome, "Valor inválido.");
            return 0;
        }
        if ($valor) {
            return 1;
        }
        return 0;
    }

    private function getDiretorioLogo() {
        return DIR_ROOT . ModelLoja::PASTA_LOGO;
    }

}
