<?php

namespace Controller;

use Model\ModelAuditoria;
use Model\ModelDesconto;
use Model\ModelFuncionalidade;
use Model\ModelPromocao;
use Persistencia\PersistenciaCategoria;
use Persistencia\PersistenciaFuncionalidade;
use Persistencia\PersistenciaPromocao;
use Utils\DateUtils;
use Utils\Dinheiro;
use Utils\Validate;

/**
 * Promoções automáticas (E53; funcionalidade isolada: sem promoção vigente tudo funciona como antes). Loja: aplicar calcula as
 * promoções vigentes sobre as linhas do carrinho (usado pelo carrinho, pela conferência do cupom e pela criação do pedido, para o
 * valor ser sempre o mesmo). Painel (Dono): lista paginada com a situação calculada, salvar (sem id cadastra; com id altera o
 * próprio registro) e remover. O pedido guarda a fotografia, então a promoção pode ser excluída mesmo já usada.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ControllerPromocao extends ControllerPadrao {

    const MENSAGEM_NAO_ENCONTRADO = "Promoção não encontrada.";
    const MENSAGEM_CATEGORIA = "Escolha uma categoria existente.";

    /**
     * Calcula as promoções vigentes hoje sobre as linhas do carrinho (só as que entram na compra) e grava em cada linha o desconto
     * e o nome da promoção. Devolve o ModelDesconto (sem promoção vigente, vazio) ou null se deu erro no banco.
     */
    public function aplicar($linhas) {
        $promocoes = [];
        // F03: com a funcionalidade desligada, nenhuma promoção automática entra (o preço promocional do produto continua)
        $funcionalidade = new PersistenciaFuncionalidade();
        if ($funcionalidade->isAtiva(ModelFuncionalidade::CHAVE_PROMOCOES)) {
            $persistencia = new PersistenciaPromocao();
            $promocoes = $persistencia->getVigentes();
            if ($promocoes === null) {
                return null;
            }
        }
        return ModelDesconto::calcular($promocoes, $linhas);
    }

    /**
     * GET (painel): paginado no servidor (pagina, por_pagina, busca no nome, ordem, direcao), com a situação de hoje.
     */
    public function listar() {
        $pagina = $this->lerPagina(PersistenciaPromocao::ORDENS);
        if ($pagina === null) {
            return;
        }
        $persistencia = new PersistenciaPromocao();
        $promocoes = $persistencia->getPagina($pagina);
        if ($promocoes === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderPagina($promocoes, $pagina);
    }

    /**
     * POST (painel): id?, nome, tipo (1 leve N pague M, 2 percentual por categoria, 3 frete grátis, 4 combo) e os campos do tipo, validade, ordem e ativo.
     * Com id altera a própria promoção (404 se não existe; nunca cria); audita promocao.salvar na mesma transação.
     */
    public function salvar() {
        $id = $this->getInteiro("id");
        $persistencia = new PersistenciaPromocao();
        $promocao = new ModelPromocao();
        if ($id !== null) {
            $promocao = $persistencia->getById($id);
            if ($promocao === null && $persistencia->isErro()) {
                $this->responderErroInterno();
                return;
            }
            if ($promocao === null) {
                $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
                return;
            }
        }

        $validate = new Validate();
        $nome = $this->getTexto("nome");
        $tipo = $this->getInteiro("tipo");
        $idCategoria = $this->getInteiro("id_categoria");
        $idCombo = $this->getInteiro("id_combo");
        $compre = $this->getInteiro("compre");
        $pague = $this->getInteiro("pague");
        $percentual = $this->lerCentavos("percentual", $validate);
        $minimo = $this->lerCentavos("minimo", $validate);
        $inicio = $this->lerData("inicio", $validate);
        $fim = $this->lerData("fim", $validate);
        $ordem = $this->getInteiro("ordem");
        if ($ordem === null) {
            $ordem = 0;
        }

        $validate->required("nome", $nome)->max("nome", $nome, ModelPromocao::TAMANHO_NOME);
        if (!ModelPromocao::isTipoValido($tipo)) {
            $validate->addError("tipo", "Escolha o tipo da promoção.");
        }
        if ($ordem < 0 || $ordem > ModelPromocao::ORDEM_MAXIMA) {
            $validate->addError("ordem", "Informe a prioridade de 0 a " . ModelPromocao::ORDEM_MAXIMA . ".");
        }
        if ($inicio !== null && $fim !== null && $fim < $inicio) {
            $validate->addError("fim", "O fim da validade não pode ser antes do início.");
        }
        $this->conferirRegra($tipo, $idCategoria, $idCombo, $compre, $pague, $percentual, $minimo, $validate);
        if ($validate->check()) {
            $this->conferirCategorias($tipo, $idCategoria, $idCombo, $validate);
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        // Campos de outro tipo não ficam gravados.
        $leve = $tipo === ModelPromocao::TIPO_LEVE;
        $comPercentual = $tipo === ModelPromocao::TIPO_PERCENTUAL || $tipo === ModelPromocao::TIPO_COMBO;
        $comCategoria = $comPercentual || ($leve && $idCategoria !== null);
        if (!$comCategoria) {
            $idCategoria = null;
        }
        if ($tipo !== ModelPromocao::TIPO_COMBO) {
            $idCombo = null;
        }
        if (!$leve) {
            $compre = null;
            $pague = null;
        }
        $percentualTexto = null;
        if ($comPercentual) {
            $percentualTexto = Dinheiro::paraTexto($percentual);
        }
        if ($tipo !== ModelPromocao::TIPO_FRETE) {
            $minimo = 0;
        }

        $antes = $promocao->getRecorteAuditoria();
        $promocao->setNome($nome)->setTipo($tipo)->setIdCategoria($idCategoria)->setIdCombo($idCombo)->setCompre($compre)->setPague($pague);
        $promocao->setPercentual($percentualTexto)->setMinimo(Dinheiro::paraTexto($minimo))->setInicio($inicio)->setFim($fim);
        $promocao->setOrdem($ordem)->setAtivo($this->lerSimNao("ativo"));

        $gravou = $this->emTransacao(function () use ($persistencia, $promocao, $id, $antes) {
            if ($id === null) {
                return $persistencia->insere($promocao) !== null
                    && $this->auditar(ModelAuditoria::PROMOCAO_SALVAR, ModelAuditoria::ENTIDADE_PROMOCAO, $promocao->getId(), null, $promocao->getRecorteAuditoria());
            }
            return $persistencia->altera($promocao)
                && $this->auditarAlteracao(ModelAuditoria::PROMOCAO_SALVAR, ModelAuditoria::ENTIDADE_PROMOCAO, $promocao->getId(), $antes, $promocao->getRecorteAuditoria());
        });
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $relida = $persistencia->getComNomes($promocao->getId());
        if ($relida === null) {
            $relida = $promocao;
        }
        if ($id === null) {
            $this->responderCriado($relida);
            return;
        }
        $this->responderSucesso($relida);
    }

    /**
     * POST (painel): id. Exclui a promoção (o pedido guarda a fotografia dela); 404 se não existe.
     */
    public function remover() {
        $id = $this->getInteiro("id");
        $persistencia = new PersistenciaPromocao();
        $promocao = null;
        if ($id !== null) {
            $promocao = $persistencia->getById($id);
        }
        if ($promocao === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($promocao === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
            return;
        }
        $antes = $promocao->getRecorteAuditoria();
        $gravou = $this->emTransacao(function () use ($persistencia, $promocao, $antes) {
            return $persistencia->delete($promocao)
                && $this->auditar(ModelAuditoria::PROMOCAO_REMOVER, ModelAuditoria::ENTIDADE_PROMOCAO, $promocao->getId(), $antes, null);
        });
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSemConteudo();
    }

    /**
     * Regras de cada tipo (erros por campo no Validate).
     */
    private function conferirRegra($tipo, $idCategoria, $idCombo, $compre, $pague, $percentual, $minimo, $validate) {
        if ($tipo === ModelPromocao::TIPO_LEVE) {
            if ($compre === null || $compre < 2 || $compre > ModelPromocao::COMPRE_MAXIMO) {
                $validate->addError("compre", "Informe de 2 a " . ModelPromocao::COMPRE_MAXIMO . " unidades.");
            } else if ($pague === null || $pague < 1 || $pague >= $compre) {
                $validate->addError("pague", "Informe quantas unidades o cliente paga: de 1 até uma a menos que o total.");
            }
        }
        if ($tipo === ModelPromocao::TIPO_PERCENTUAL || $tipo === ModelPromocao::TIPO_COMBO) {
            if ($percentual === null || $percentual < 1 || $percentual > ModelPromocao::PERCENTUAL_MAXIMO) {
                $validate->addError("percentual", "Informe o percentual de 0,01 a 90.");
            }
            if ($idCategoria === null) {
                $validate->addError("id_categoria", self::MENSAGEM_CATEGORIA);
            }
        }
        if ($tipo === ModelPromocao::TIPO_COMBO) {
            if ($idCombo === null) {
                $validate->addError("id_combo", self::MENSAGEM_CATEGORIA);
            } else if ($idCombo === $idCategoria) {
                $validate->addError("id_combo", "Escolha duas categorias diferentes.");
            }
        }
        if ($tipo === ModelPromocao::TIPO_FRETE && ($minimo === null || $minimo < 1)) {
            $validate->addError("minimo", "Informe a compra mínima para o frete grátis.");
        }
    }

    /**
     * As categorias informadas precisam existir.
     */
    private function conferirCategorias($tipo, $idCategoria, $idCombo, $validate) {
        $persistencia = new PersistenciaCategoria();
        $ids = [];
        if ($idCategoria !== null) {
            $ids["id_categoria"] = $idCategoria;
        }
        if ($tipo === ModelPromocao::TIPO_COMBO && $idCombo !== null) {
            $ids["id_combo"] = $idCombo;
        }
        foreach ($ids as $campo => $idCadastro) {
            if ($persistencia->getById($idCadastro) === null) {
                $validate->addError($campo, self::MENSAGEM_CATEGORIA);
            }
        }
    }

    /**
     * Valor em reais (ou % no percentual) em centavos inteiros (centésimos); null se vazio; inválido ou com mais de 2 casas
     * vai para o Validate.
     */
    private function lerCentavos($nome, $validate) {
        $valor = $this->getDecimal($nome);
        if ($valor === null) {
            return null;
        }
        $centavos = (int) round($valor * 100);
        if (abs($valor * 100 - $centavos) > 0.0001 || $centavos < 0 || $centavos > 99999999) {
            $validate->addError($nome, "Informe um valor válido, com até 2 casas.");
            return null;
        }
        return $centavos;
    }

    /** Lê uma data AAAA-MM-DD opcional; data inválida vira erro no campo e devolve null. */
    private function lerData($nome, $validate) {
        $data = $this->getTexto($nome);
        if ($data === null) {
            return null;
        }
        if (!DateUtils::isDataValida($data)) {
            $validate->addError($nome, "Informe a data no formato AAAA-MM-DD.");
            return null;
        }
        return $data;
    }

    /** Lê um campo sim/não e devolve 1 ou 0 para gravar. */
    private function lerSimNao($nome) {
        if ($this->getBooleano($nome) === true) {
            return 1;
        }
        return 0;
    }

}
