<?php

namespace Controller;

use Exception;
use Model\ModelLoja;
use Persistencia\PersistenciaLoja;
use Utils\Log;
use Utils\Sanitizacao;
use Utils\Upload;
use Utils\Validate;

use const DIR_ROOT;

/**
 * API dos dados da loja (nome, localização, logo, cor principal, filtros, WhatsApp e modal do produto): leitura pública
 * e edição pelo administrador.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ControllerLoja extends ControllerPadrao {

    /**
     * GET: os dados da loja (nome e cor padrão se ainda não foram cadastrados).
     */
    public function obter() {
        $persistencia = new PersistenciaLoja();
        $this->responderSucesso($persistencia->getAtualOuPadrao());
    }

    /**
     * POST multipart (nome, sigla?, localizacao, cor_principal, cor_/seguir_/percentual_ da pagina e da superficie (fundos),
     * fonte, tamanho_fonte, logo? arquivo, remover_logo?): grava a loja;
     * cria o registro se não existe. A fonte precisa ser uma das ModelLoja::FONTES.
     * A logo antiga só é apagada depois de gravar; se a gravação falhar, a nova é apagada.
     */
    public function salvar() {
        $nome = $this->getTexto("nome");
        $sigla = $this->getTexto("sigla");
        $localizacao = $this->getTexto("localizacao");
        $cor = $this->getTexto("cor_principal");
        $corPagina = $this->getTexto("cor_pagina");
        $percentualPagina = $this->getDecimal("percentual_pagina");
        $corSuperficie = $this->getTexto("cor_superficie");
        $percentualSuperficie = $this->getDecimal("percentual_superficie");
        $fonte = $this->getTexto("fonte");
        $tamanhoFonte = $this->getInteiro("tamanho_fonte");
        $removerLogo = $this->getBooleano("remover_logo") === true;
        $arquivos = $this->getRequest()->getArquivos("logo");

        $validate = new Validate();
        $validate->required("nome", $nome)->max("nome", $nome, ModelLoja::TAMANHO_NOME);
        $validate->max("sigla", $sigla, ModelLoja::TAMANHO_SIGLA);
        $validate->max("localizacao", $localizacao, ModelLoja::TAMANHO_LOCALIZACAO);
        $validate->required("cor_principal", $cor)->hexadecimal("cor_principal", $cor);
        $seguirPagina = $this->getLigado("seguir_pagina", $validate);
        $seguirSuperficie = $this->getLigado("seguir_superficie", $validate);
        $validate->required("cor_pagina", $corPagina)->hexadecimal("cor_pagina", $corPagina);
        $validate->required("cor_superficie", $corSuperficie)->hexadecimal("cor_superficie", $corSuperficie);
        $validate->required("percentual_pagina", $percentualPagina)
            ->minValor("percentual_pagina", $percentualPagina, ModelLoja::PERCENTUAL_MINIMO)
            ->maxValor("percentual_pagina", $percentualPagina, ModelLoja::PERCENTUAL_MAXIMO);
        $validate->required("percentual_superficie", $percentualSuperficie)
            ->minValor("percentual_superficie", $percentualSuperficie, ModelLoja::PERCENTUAL_MINIMO)
            ->maxValor("percentual_superficie", $percentualSuperficie, ModelLoja::PERCENTUAL_MAXIMO);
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
        $loja->setLocalizacao($localizacao);
        $loja->setCorPrincipal(strtolower($cor));
        $loja->setCorPagina(strtolower($corPagina));
        $loja->setSeguirPagina($seguirPagina);
        $loja->setPercentualPagina(round($percentualPagina, 1));
        $loja->setCorSuperficie(strtolower($corSuperficie));
        $loja->setSeguirSuperficie($seguirSuperficie);
        $loja->setPercentualSuperficie(round($percentualSuperficie, 1));
        $loja->setFonte($fonte);
        $loja->setTamanhoFonte($tamanhoFonte);

        try {
            if ($novo) {
                $gravou = $persistencia->insere($loja) !== null;
            } else {
                $gravou = $persistencia->altera($loja);
            }
        } catch (Exception $ex) {
            Log::erro("Erro ao gravar os dados da loja", $ex);
            $gravou = false;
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
     * POST (busca, tamanho, modelo, cor: sim/não): quais filtros aparecem no catálogo; cria o registro se não existe.
     */
    public function salvarFiltros() {
        $validate = new Validate();
        $busca = $this->getLigado("busca", $validate);
        $tamanho = $this->getLigado("tamanho", $validate);
        $modelo = $this->getLigado("modelo", $validate);
        $cor = $this->getLigado("cor", $validate);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaLoja();
        $loja = $persistencia->getAtual();
        $novo = $loja === null;
        if ($novo) {
            $loja = new ModelLoja();
        }
        $loja->setFiltroBusca($busca);
        $loja->setFiltroTamanho($tamanho);
        $loja->setFiltroModelo($modelo);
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
     * POST (whatsapp, instagram, mensagem_whatsapp, mensagem_produto): redes sociais da loja. Número do WhatsApp (opcional,
     * máscara ignorada), @ do Instagram (opcional, o "@" é ignorado), frase do botão flutuante e mensagem do botão do modal
     * do produto, com as variáveis {produto}, {cor}, {tamanho} e {modelo}.
     */
    public function salvarRedes() {
        $whatsapp = Sanitizacao::digitos($this->getTexto("whatsapp"));
        $instagram = ModelLoja::normalizarInstagram($this->getTexto("instagram"));
        $mensagemWhatsapp = $this->getTexto("mensagem_whatsapp");
        $mensagemProduto = $this->getTexto("mensagem_produto");

        $validate = new Validate();
        $validate->telefone("whatsapp", $whatsapp);
        if ($instagram !== null && !ModelLoja::isInstagramValido($instagram)) {
            $validate->addError("instagram", "Informe o @ do Instagram só com letras, números, ponto e sublinhado (até " . ModelLoja::TAMANHO_INSTAGRAM . " caracteres).");
        }
        $validate->required("mensagem_whatsapp", $mensagemWhatsapp)->max("mensagem_whatsapp", $mensagemWhatsapp, ModelLoja::TAMANHO_MENSAGEM);
        $validate->required("mensagem_produto", $mensagemProduto)->max("mensagem_produto", $mensagemProduto, ModelLoja::TAMANHO_MENSAGEM);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaLoja();
        $loja = $persistencia->getAtual();
        $novo = $loja === null;
        if ($novo) {
            $loja = new ModelLoja();
        }
        $loja->setWhatsapp($whatsapp);
        $loja->setInstagram($instagram);
        $loja->setMensagemWhatsapp($mensagemWhatsapp);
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
     * POST (preco, oferta, cores, tamanhos, modelo, sku, descricao, desconto, segunda_imagem, ultimas: sim/não;
     * texto_oferta; posicao_oferta, um dos 4 cantos da imagem): o que o card do produto mostra no catálogo; cria o registro
     * se não existe.
     */
    public function salvarCard() {
        $validate = new Validate();
        $cardPreco = $this->getLigado("preco", $validate);
        $cardOferta = $this->getLigado("oferta", $validate);
        $cardCores = $this->getLigado("cores", $validate);
        $cardTamanhos = $this->getLigado("tamanhos", $validate);
        $cardModelo = $this->getLigado("modelo", $validate);
        $cardSku = $this->getLigado("sku", $validate);
        $cardDescricao = $this->getLigado("descricao", $validate);
        $cardDesconto = $this->getLigado("desconto", $validate);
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
        $novo = $loja === null;
        if ($novo) {
            $loja = new ModelLoja();
        }
        $loja->setCardPreco($cardPreco);
        $loja->setCardOferta($cardOferta);
        $loja->setCardCores($cardCores);
        $loja->setCardTamanhos($cardTamanhos);
        $loja->setCardModelo($cardModelo);
        $loja->setCardSku($cardSku);
        $loja->setCardDescricao($cardDescricao);
        $loja->setCardDesconto($cardDesconto);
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
     * POST (imagens, preco, oferta, sku, modelo, descricao, cores, tamanhos, etiqueta, aviso, botao: sim/não;
     * texto_etiqueta, texto_oferta, texto_aviso, texto_botao): o que o modal do produto mostra; cria o registro se não existe.
     * A mensagem do botão do WhatsApp fica em salvarRedes.
     */
    public function salvarModal() {
        $validate = new Validate();
        $modalImagens = $this->getLigado("imagens", $validate);
        $modalPreco = $this->getLigado("preco", $validate);
        $modalOferta = $this->getLigado("oferta", $validate);
        $modalSku = $this->getLigado("sku", $validate);
        $modalModelo = $this->getLigado("modelo", $validate);
        $modalDescricao = $this->getLigado("descricao", $validate);
        $modalCores = $this->getLigado("cores", $validate);
        $modalTamanhos = $this->getLigado("tamanhos", $validate);
        $modalEtiqueta = $this->getLigado("etiqueta", $validate);
        $modalAviso = $this->getLigado("aviso", $validate);
        $modalBotao = $this->getLigado("botao", $validate);
        $modalTextoEtiqueta = $this->getTexto("texto_etiqueta");
        $modalTextoOferta = $this->getTexto("texto_oferta");
        $modalTextoAviso = $this->getTexto("texto_aviso");
        $modalTextoBotao = $this->getTexto("texto_botao");
        $validate->required("texto_etiqueta", $modalTextoEtiqueta)->max("texto_etiqueta", $modalTextoEtiqueta, ModelLoja::TAMANHO_MODAL_ETIQUETA);
        $validate->required("texto_oferta", $modalTextoOferta)->max("texto_oferta", $modalTextoOferta, ModelLoja::TAMANHO_MODAL_OFERTA);
        $validate->required("texto_aviso", $modalTextoAviso)->max("texto_aviso", $modalTextoAviso, ModelLoja::TAMANHO_MODAL_AVISO);
        $validate->required("texto_botao", $modalTextoBotao)->max("texto_botao", $modalTextoBotao, ModelLoja::TAMANHO_MODAL_BOTAO);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaLoja();
        $loja = $persistencia->getAtual();
        $novo = $loja === null;
        if ($novo) {
            $loja = new ModelLoja();
        }
        $loja->setModalImagens($modalImagens);
        $loja->setModalPreco($modalPreco);
        $loja->setModalOferta($modalOferta);
        $loja->setModalSku($modalSku);
        $loja->setModalModelo($modalModelo);
        $loja->setModalDescricao($modalDescricao);
        $loja->setModalCores($modalCores);
        $loja->setModalTamanhos($modalTamanhos);
        $loja->setModalEtiqueta($modalEtiqueta);
        $loja->setModalAviso($modalAviso);
        $loja->setModalBotao($modalBotao);
        $loja->setModalTextoEtiqueta($modalTextoEtiqueta);
        $loja->setModalTextoOferta($modalTextoOferta);
        $loja->setModalTextoAviso($modalTextoAviso);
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
