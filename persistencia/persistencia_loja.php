<?php

namespace Persistencia;

use Model\ModelLoja;

/**
 * Persistência dos dados da loja (registro único).
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaLoja extends PersistenciaPadrao {

    public function getModelClass() {
        return ModelLoja::class;
    }

    public function getTable() {
        return "loja";
    }

    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("nome")->notNull();
        $this->addColuna("sigla", "siglaPersonalizada");
        $this->addColuna("localizacao");
        $this->addColuna("logo");
        $this->addColuna("cor_principal", "corPrincipal")->notNull();
        $this->addColuna("cor_pagina", "corPagina")->notNull();
        $this->addColuna("seguir_pagina", "seguirPagina")->notNull();
        $this->addColuna("percentual_pagina", "percentualPagina")->notNull();
        $this->addColuna("cor_superficie", "corSuperficie")->notNull();
        $this->addColuna("seguir_superficie", "seguirSuperficie")->notNull();
        $this->addColuna("percentual_superficie", "percentualSuperficie")->notNull();
        $this->addColuna("fonte")->notNull();
        $this->addColuna("tamanho_fonte", "tamanhoFonte")->notNull();
        $this->addColuna("filtro_busca", "filtroBusca")->notNull();
        $this->addColuna("filtro_tamanho", "filtroTamanho")->notNull();
        $this->addColuna("filtro_modelo", "filtroModelo")->notNull();
        $this->addColuna("filtro_cor", "filtroCor")->notNull();
        $this->addColuna("whatsapp");
        $this->addColuna("instagram");
        $this->addColuna("mensagem_whatsapp", "mensagemWhatsapp")->notNull();
        $this->addColuna("mensagem_produto", "mensagemProduto")->notNull();
        $this->addColuna("modal_imagens", "modalImagens")->notNull();
        $this->addColuna("modal_preco", "modalPreco")->notNull();
        $this->addColuna("modal_oferta", "modalOferta")->notNull();
        $this->addColuna("modal_sku", "modalSku")->notNull();
        $this->addColuna("modal_modelo", "modalModelo")->notNull();
        $this->addColuna("modal_descricao", "modalDescricao")->notNull();
        $this->addColuna("modal_cores", "modalCores")->notNull();
        $this->addColuna("modal_tamanhos", "modalTamanhos")->notNull();
        $this->addColuna("modal_etiqueta", "modalEtiqueta")->notNull();
        $this->addColuna("modal_aviso", "modalAviso")->notNull();
        $this->addColuna("modal_botao", "modalBotao")->notNull();
        $this->addColuna("modal_texto_etiqueta", "modalTextoEtiqueta")->notNull();
        $this->addColuna("modal_texto_oferta", "modalTextoOferta")->notNull();
        $this->addColuna("modal_texto_aviso", "modalTextoAviso")->notNull();
        $this->addColuna("modal_texto_botao", "modalTextoBotao")->notNull();
        $this->addColuna("card_preco", "cardPreco")->notNull();
        $this->addColuna("card_oferta", "cardOferta")->notNull();
        $this->addColuna("card_cores", "cardCores")->notNull();
        $this->addColuna("card_tamanhos", "cardTamanhos")->notNull();
        $this->addColuna("card_modelo", "cardModelo")->notNull();
        $this->addColuna("card_sku", "cardSku")->notNull();
        $this->addColuna("card_descricao", "cardDescricao")->notNull();
        $this->addColuna("card_desconto", "cardDesconto")->notNull();
        $this->addColuna("card_segunda_imagem", "cardSegundaImagem")->notNull();
        $this->addColuna("card_ultimas", "cardUltimas")->notNull();
        $this->addColuna("card_texto_oferta", "cardTextoOferta")->notNull();
        $this->addColuna("card_posicao_oferta", "cardPosicaoOferta")->notNull();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
    }

    /**
     * Retorna a loja (o primeiro registro), ou null se ainda não existe.
     */
    public function getAtual() {
        return $this->getModelBySql("SELECT * FROM loja ORDER BY id LIMIT 1");
    }

    /**
     * Loja para as telas e e-mails: sem registro (ou com erro no banco), usa nome e cor padrão.
     */
    public function getAtualOuPadrao() {
        $loja = $this->getAtual();
        if ($loja === null) {
            return new ModelLoja();
        }
        return $loja;
    }

}
