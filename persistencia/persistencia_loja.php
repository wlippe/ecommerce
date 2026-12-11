<?php

namespace Persistencia;

use Model\ModelFuncionalidade;
use Model\ModelLoja;

/**
 * Persistência dos dados da loja (registro único).
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaLoja extends PersistenciaPadrao {

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelLoja::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "loja";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("nome")->notNull();
        $this->addColuna("sigla", "siglaPersonalizada");
        $this->addColuna("texto_rodape", "textoRodape");
        $this->addColuna("logo");
        $this->addColuna("cor_principal", "corPrincipal")->notNull();
        $this->addColuna("cor_pagina", "corPagina")->notNull();
        $this->addColuna("seguir_pagina", "seguirPagina")->notNull();
        $this->addColuna("percentual_pagina", "percentualPagina")->notNull();
        $this->addColuna("cor_cards", "corCards")->notNull();
        $this->addColuna("seguir_cards", "seguirCards")->notNull();
        $this->addColuna("percentual_cards", "percentualCards")->notNull();
        $this->addColuna("fonte")->notNull();
        $this->addColuna("tamanho_fonte", "tamanhoFonte")->notNull();
        $this->addColuna("filtro_busca", "filtroBusca")->notNull();
        $this->addColuna("filtro_tamanho", "filtroTamanho")->notNull();
        $this->addColuna("filtro_modelagem", "filtroModelagem")->notNull();
        $this->addColuna("filtro_categoria", "filtroCategoria")->notNull();
        $this->addColuna("filtro_cor", "filtroCor")->notNull();
        $this->addColuna("filtro_ordem", "filtroOrdem")->notNull();
        $this->addColuna("filtro_preco", "filtroPreco")->notNull();
        $this->addColuna("whatsapp");
        $this->addColuna("instagram");
        $this->addColuna("razao_social", "razaoSocial");
        $this->addColuna("documento");
        $this->addColuna("cep");
        $this->addColuna("logradouro");
        $this->addColuna("numero");
        $this->addColuna("complemento");
        $this->addColuna("bairro");
        $this->addColuna("cidade");
        $this->addColuna("uf");
        $this->addColuna("email_contato", "emailContato");
        $this->addColuna("telefone_contato", "telefoneContato");
        $this->addColuna("paginas")->notNull();
        $this->addColuna("legais")->notNull();
        $this->addColuna("legais_razao_social", "legaisRazaoSocial")->notNull();
        $this->addColuna("legais_documento", "legaisDocumento")->notNull();
        $this->addColuna("legais_endereco", "legaisEndereco")->notNull();
        $this->addColuna("legais_email", "legaisEmail")->notNull();
        $this->addColuna("legais_telefone", "legaisTelefone")->notNull();
        $this->addColuna("mensagem_flutuante", "mensagemFlutuante")->notNull();
        $this->addColuna("mensagem_produto", "mensagemProduto")->notNull();
        $this->addColuna("modal_imagens", "modalImagens")->notNull();
        $this->addColuna("modal_preco", "modalPreco")->notNull();
        $this->addColuna("modal_oferta", "modalOferta")->notNull();
        $this->addColuna("modal_sku", "modalSku")->notNull();
        $this->addColuna("modal_modelagem", "modalModelagem")->notNull();
        $this->addColuna("modal_descricao", "modalDescricao")->notNull();
        $this->addColuna("modal_cores", "modalCores")->notNull();
        $this->addColuna("modal_tamanhos", "modalTamanhos")->notNull();
        $this->addColuna("modal_etiqueta", "modalEtiqueta")->notNull();
        $this->addColuna("modal_informativo", "modalInformativo")->notNull();
        $this->addColuna("modal_botao", "modalBotao")->notNull();
        $this->addColuna("modal_texto_etiqueta", "modalTextoEtiqueta")->notNull();
        $this->addColuna("modal_texto_oferta", "modalTextoOferta")->notNull();
        $this->addColuna("modal_texto_informativo", "modalTextoInformativo")->notNull();
        $this->addColuna("modal_texto_botao", "modalTextoBotao")->notNull();
        $this->addColuna("card_preco", "cardPreco")->notNull();
        $this->addColuna("card_desconto", "cardDesconto")->notNull();
        $this->addColuna("card_selo", "cardSelo")->notNull();
        $this->addColuna("card_cores", "cardCores")->notNull();
        $this->addColuna("card_tamanhos", "cardTamanhos")->notNull();
        $this->addColuna("card_modelagem", "cardModelagem")->notNull();
        $this->addColuna("card_sku", "cardSku")->notNull();
        $this->addColuna("card_descricao", "cardDescricao")->notNull();
        $this->addColuna("card_oferta", "cardOferta")->notNull();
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

    /**
     * Loja para o público (telas, e-mails e GET /api/loja): igual a getAtualOuPadrao, sem os dados legais ocultos.
     */
    public function getPublicaOuPadrao() {
        $loja = $this->getAtualOuPadrao();
        $publica = $loja->paraPublico();
        // F03: sem a funcionalidade, o contato some do público (continua gravado em Personalizar site → Redes sociais).
        $funcionalidade = new PersistenciaFuncionalidade();
        if (!$funcionalidade->isAtiva(ModelFuncionalidade::CHAVE_WHATSAPP)) {
            $publica->setWhatsapp(null);
        }
        if (!$funcionalidade->isAtiva(ModelFuncionalidade::CHAVE_INSTAGRAM)) {
            $publica->setInstagram(null);
        }
        return $publica;
    }

}
