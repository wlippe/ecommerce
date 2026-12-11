<?php

namespace Controller;

use Model\ModelPergunta;
use Persistencia\PersistenciaPergunta;
use Utils\Validate;

/**
 * API das perguntas frequentes: leitura pública (só as ativas, por ordem) e, no painel, lista paginada, cadastro/edição, exclusão e
 * troca de posição. Pergunta e resposta são texto puro: nunca são interpretadas como HTML.
 * @author Walter Felipe Bachmann
 * @since 29/11/2026
 */
class ControllerPergunta extends ControllerPadrao {

    const MENSAGEM_NAO_ENCONTRADA = "Pergunta não encontrada.";
    const DIRECAO_SUBIR = "subir";
    const DIRECAO_DESCER = "descer";

    /**
     * GET público: as perguntas ativas, na ordem da loja ([] se não há nenhuma ou se as páginas da loja estão desligadas).
     */
    public function listar() {
        $persistencia = new PersistenciaPergunta();
        $perguntas = $persistencia->getAtivas();
        if ($perguntas === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($perguntas);
    }

    /**
     * Painel, GET: todas as perguntas, paginado no servidor (pagina, por_pagina, busca na pergunta e na resposta, ordem, direcao).
     */
    public function todas() {
        $pagina = $this->lerPagina(PersistenciaPergunta::ORDENS);
        if ($pagina === null) {
            return;
        }
        $persistencia = new PersistenciaPergunta();
        $perguntas = $persistencia->getPagina($pagina);
        if ($perguntas === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderPagina($perguntas, $pagina);
    }

    /**
     * POST (id?, pergunta, resposta, ativo): sem id cadastra no fim da lista; com id altera a própria pergunta (404 se não existe,
     * nunca cria na edição). Quebras de linha da resposta viram LF.
     */
    public function salvar() {
        $id = $this->getInteiro("id");
        $persistencia = new PersistenciaPergunta();
        $model = new ModelPergunta();
        if ($id !== null) {
            $model = $persistencia->getById($id);
            if ($model === null && $persistencia->isErro()) {
                $this->responderErroInterno();
                return;
            }
            if ($model === null) {
                $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
                return;
            }
        }

        $texto = $this->getTexto("pergunta");
        $resposta = $this->getTexto("resposta");
        if ($resposta !== null) {
            $resposta = str_replace(["\r\n", "\r"], "\n", $resposta);
        }
        $ativo = $this->getBooleano("ativo");

        $validate = new Validate();
        $validate->required("pergunta", $texto)->max("pergunta", $texto, ModelPergunta::TAMANHO_PERGUNTA);
        $validate->required("resposta", $resposta)->max("resposta", $resposta, ModelPergunta::TAMANHO_RESPOSTA);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $model->setPergunta($texto);
        $model->setResposta($resposta);
        if ($ativo !== null) {
            $model->setAtivo((int) $ativo);
        }
        if ($id === null) {
            $proxima = $persistencia->getProximaOrdem();
            if ($proxima === null) {
                $this->responderErroInterno();
                return;
            }
            $model->setOrdem($proxima);
            if ($persistencia->insere($model) === null) {
                $this->responderErroInterno();
                return;
            }
        } else if (!$persistencia->altera($model)) {
            $this->responderErroInterno();
            return;
        }

        $salva = $persistencia->getById($model->getId());
        if ($salva === null) {
            $this->responderErroInterno();
            return;
        }
        if ($id === null) {
            $this->responderCriado($salva);
            return;
        }
        $this->responderSucesso($salva);
    }

    /**
     * POST (id): exclui a pergunta; 204. Inexistente responde 404.
     */
    public function remover() {
        $id = $this->getInteiro("id");
        if ($id === null) {
            $validate = new Validate();
            $validate->addError("id", "Informe a pergunta a excluir.");
            $this->responderErroValidacao($validate);
            return;
        }
        $persistencia = new PersistenciaPergunta();
        $model = $persistencia->getById($id);
        if ($model === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($model === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        if (!$persistencia->delete($model)) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSemConteudo();
    }

    /**
     * POST (id, direcao: subir ou descer): troca a posição da pergunta com a vizinha, numa transação com a lista travada. Na ponta
     * da lista não há o que trocar e responde 204 do mesmo jeito.
     */
    public function ordem() {
        $id = $this->getInteiro("id");
        $direcao = $this->getTexto("direcao");
        $validate = new Validate();
        $validate->required("id", $id);
        if ($direcao !== self::DIRECAO_SUBIR && $direcao !== self::DIRECAO_DESCER) {
            $validate->addError("direcao", "Informe subir ou descer.");
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaPergunta();
        $achou = false;
        $gravou = $this->emTransacao(function () use ($persistencia, $id, $direcao, &$achou) {
            $perguntas = $persistencia->bloquearTodas();
            if ($perguntas === null) {
                return false;
            }
            $posicao = null;
            foreach ($perguntas as $indice => $pergunta) {
                if ((int) $pergunta->getId() === $id) {
                    $posicao = $indice;
                }
            }
            if ($posicao === null) {
                return true;
            }
            $achou = true;
            $vizinha = $posicao + 1;
            if ($direcao === self::DIRECAO_SUBIR) {
                $vizinha = $posicao - 1;
            }
            if (!isset($perguntas[$vizinha])) {
                return true;
            }
            // Troca as posições na lista e regrava a ordem 1..n só do que mudou (ordens iguais não travam a troca).
            $troca = $perguntas[$posicao];
            $perguntas[$posicao] = $perguntas[$vizinha];
            $perguntas[$vizinha] = $troca;
            foreach ($perguntas as $indice => $pergunta) {
                if ((int) $pergunta->getOrdem() !== $indice + 1 && !$persistencia->gravarOrdem($pergunta->getId(), $indice + 1)) {
                    return false;
                }
            }
            return true;
        });
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        if (!$achou) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        $this->responderSemConteudo();
    }

}
