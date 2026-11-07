<?php

namespace Controller;

use Model\ModelBanner;
use Persistencia\PersistenciaBanner;
use Utils\HttpStatus;
use Utils\Validate;

/**
 * API do banner da vitrine: leitura pública (catálogo) e edição pelo administrador.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ControllerBanner extends ControllerPadrao {

    /**
     * GET: o banner da loja, ou null se ainda não foi cadastrado.
     */
    public function obter() {
        $persistencia = new PersistenciaBanner();
        $this->responderSucesso($persistencia->getAtual());
    }

    /**
     * POST (etiqueta, titulo, texto, exibir, cor_inicial, cor_final, seguir_/percentual_ inicial e final (seguir a cor principal), altura, tamanho_*, negrito_* e italico_* de etiqueta, titulo e texto):
     * grava o banner; cria o registro se ainda não existe.
     */
    public function salvar() {
        $etiqueta = $this->getTexto("etiqueta");
        $titulo = $this->getTexto("titulo");
        $texto = $this->getTexto("texto");
        $exibir = $this->getBooleano("exibir");
        $corInicial = $this->getTexto("cor_inicial");
        $corFinal = $this->getTexto("cor_final");
        $percentualInicial = $this->getDecimal("percentual_inicial");
        $percentualFinal = $this->getDecimal("percentual_final");
        $altura = $this->getInteiro("altura");
        $tamanhoEtiqueta = $this->getInteiro("tamanho_etiqueta");
        $tamanhoTitulo = $this->getInteiro("tamanho_titulo");
        $tamanhoTexto = $this->getInteiro("tamanho_texto");

        $validate = new Validate();
        $negritoEtiqueta = $this->getLigado("negrito_etiqueta", $validate);
        $negritoTitulo = $this->getLigado("negrito_titulo", $validate);
        $negritoTexto = $this->getLigado("negrito_texto", $validate);
        $italicoEtiqueta = $this->getLigado("italico_etiqueta", $validate);
        $italicoTitulo = $this->getLigado("italico_titulo", $validate);
        $italicoTexto = $this->getLigado("italico_texto", $validate);
        $validate->required("etiqueta", $etiqueta)->max("etiqueta", $etiqueta, ModelBanner::TAMANHO_ETIQUETA);
        $validate->required("titulo", $titulo)->max("titulo", $titulo, ModelBanner::TAMANHO_TITULO);
        $validate->required("texto", $texto)->max("texto", $texto, ModelBanner::TAMANHO_TEXTO);
        if ($exibir === null) {
            $validate->addError("exibir", "Informe se o banner aparece na vitrine.");
        }
        $validate->required("cor_inicial", $corInicial)->hexadecimal("cor_inicial", $corInicial);
        $validate->required("cor_final", $corFinal)->hexadecimal("cor_final", $corFinal);
        $seguirInicial = $this->getLigado("seguir_inicial", $validate);
        $seguirFinal = $this->getLigado("seguir_final", $validate);
        $validate->required("percentual_inicial", $percentualInicial)
            ->minValor("percentual_inicial", $percentualInicial, ModelBanner::PERCENTUAL_MINIMO)
            ->maxValor("percentual_inicial", $percentualInicial, ModelBanner::PERCENTUAL_MAXIMO);
        $validate->required("percentual_final", $percentualFinal)
            ->minValor("percentual_final", $percentualFinal, ModelBanner::PERCENTUAL_MINIMO)
            ->maxValor("percentual_final", $percentualFinal, ModelBanner::PERCENTUAL_MAXIMO);
        $validate->required("altura", $altura)
            ->minValor("altura", $altura, ModelBanner::ALTURA_MINIMA)
            ->maxValor("altura", $altura, ModelBanner::ALTURA_MAXIMA);
        $validate->required("tamanho_etiqueta", $tamanhoEtiqueta)
            ->minValor("tamanho_etiqueta", $tamanhoEtiqueta, ModelBanner::FONTE_ETIQUETA_MINIMA)
            ->maxValor("tamanho_etiqueta", $tamanhoEtiqueta, ModelBanner::FONTE_ETIQUETA_MAXIMA);
        $validate->required("tamanho_titulo", $tamanhoTitulo)
            ->minValor("tamanho_titulo", $tamanhoTitulo, ModelBanner::FONTE_TITULO_MINIMA)
            ->maxValor("tamanho_titulo", $tamanhoTitulo, ModelBanner::FONTE_TITULO_MAXIMA);
        $validate->required("tamanho_texto", $tamanhoTexto)
            ->minValor("tamanho_texto", $tamanhoTexto, ModelBanner::FONTE_TEXTO_MINIMA)
            ->maxValor("tamanho_texto", $tamanhoTexto, ModelBanner::FONTE_TEXTO_MAXIMA);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaBanner();
        $banner = $persistencia->getAtual();
        if ($banner === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        $novo = $banner === null;
        if ($novo) {
            $banner = new ModelBanner();
        }
        $banner->setEtiqueta($etiqueta);
        $banner->setTitulo($titulo);
        $banner->setTexto($texto);
        $banner->setCorInicial(strtolower($corInicial));
        $banner->setCorFinal(strtolower($corFinal));
        $banner->setSeguirInicial($seguirInicial);
        $banner->setPercentualInicial(round($percentualInicial, 1));
        $banner->setSeguirFinal($seguirFinal);
        $banner->setPercentualFinal(round($percentualFinal, 1));
        $banner->setAltura($altura);
        $banner->setTamanhoEtiqueta($tamanhoEtiqueta);
        $banner->setTamanhoTitulo($tamanhoTitulo);
        $banner->setTamanhoTexto($tamanhoTexto);
        $banner->setNegritoEtiqueta($negritoEtiqueta);
        $banner->setNegritoTitulo($negritoTitulo);
        $banner->setNegritoTexto($negritoTexto);
        $banner->setItalicoEtiqueta($italicoEtiqueta);
        $banner->setItalicoTitulo($italicoTitulo);
        $banner->setItalicoTexto($italicoTexto);
        if ($exibir) {
            $banner->setExibir(1);
        } else {
            $banner->setExibir(0);
        }

        if ($novo) {
            $gravou = $persistencia->insere($banner) !== null;
        } else {
            $gravou = $persistencia->altera($banner);
        }
        if (!$gravou) {
            $this->responderErro("Não foi possível salvar o banner. Tente novamente.", HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }
        $this->responderSucesso($banner);
    }

    /**
     * Lê uma opção sim/não (negrito, itálico) como 1 ou 0 para a coluna; ausente ou inválida vira erro no Validate.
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

}
