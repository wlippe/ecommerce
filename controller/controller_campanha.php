<?php

namespace Controller;

use Model\ModelAuditoria;
use Model\ModelCampanha;
use Model\ModelGrupo;
use Persistencia\PersistenciaCampanha;
use Persistencia\PersistenciaInscricao;
use Utils\HttpStatus;
use Utils\Validate;

/**
 * Campanhas de e-mail do painel (E56, só o Dono; funcionalidade isolada). Lista paginada, prévia do segmento, salvar (rascunho),
 * iniciar e cancelar, tudo auditado na mesma transação e por UPDATE condicional. O envio em lotes é da fila das tarefas
 * (ControllerTarefa) e só vai para e-mails com a inscrição da newsletter confirmada. Não há exclusão.
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class ControllerCampanha extends ControllerPadrao {

    const MENSAGEM_NAO_ENCONTRADA = "Campanha não encontrada.";
    const MENSAGEM_FORA_DO_RASCUNHO = "Só é possível alterar uma campanha em rascunho.";
    const MENSAGEM_NAO_INICIAVEL = "Só uma campanha em rascunho pode ser iniciada.";
    const MENSAGEM_SEM_DESTINATARIOS = "Este segmento não tem nenhum destinatário agora.";
    const MENSAGEM_MUDOU = "A campanha mudou; atualize a tela.";
    const MENSAGEM_NAO_CANCELAVEL = "Esta campanha já foi concluída ou cancelada.";

    /**
     * GET (painel): pagina, por_pagina, busca (assunto), ordem, direcao → campanhas com enviados e falhas.
     */
    public function listar() {
        $pagina = $this->lerPagina(PersistenciaCampanha::ORDENS);
        if ($pagina === null) {
            return;
        }
        $persistencia = new PersistenciaCampanha();
        $campanhas = $persistencia->getPagina($pagina);
        if ($campanhas === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderPagina($campanhas, $pagina);
    }

    /**
     * GET (painel): ?segmento=N → {nome, quantidade}: quantos destinatários o segmento tem agora (só inscrição confirmada).
     */
    public function previa() {
        $segmento = $this->getQueryInteiro("segmento");
        if (!ModelCampanha::isSegmentoValido($segmento)) {
            $validate = new Validate();
            $validate->addError("segmento", "Escolha o segmento.");
            $this->responderErroValidacao($validate);
            return;
        }
        $persistencia = new PersistenciaInscricao();
        $total = $persistencia->contarDestinatarios($segmento);
        if ($total === null) {
            $this->responderErroInterno();
            return;
        }
        $modelo = new ModelCampanha();
        $modelo->setSegmento($segmento);
        $grupo = new ModelGrupo();
        $grupo->setNome($modelo->getSegmentoDescricao())->setQuantidade($total);
        $this->responderSucesso($grupo);
    }

    /**
     * POST (painel): id?, assunto, mensagem (texto puro), segmento (1 a 3). Sem id cadastra um rascunho; com id altera a própria
     * campanha, só em rascunho (404 se não existe, 422 fora do rascunho; nunca cria na edição). Auditado (campanha.salvar).
     */
    public function salvar() {
        $id = $this->getInteiro("id");
        $persistencia = new PersistenciaCampanha();
        $campanha = new ModelCampanha();
        if ($id !== null) {
            $campanha = $this->buscar($persistencia, $id);
            if ($campanha === null) {
                return;
            }
        }

        $validate = new Validate();
        $assunto = $this->getTexto("assunto");
        $mensagem = $this->getTexto("mensagem");
        if ($mensagem !== null) {
            $mensagem = str_replace(["\r\n", "\r"], "\n", $mensagem);
        }
        $segmento = $this->getInteiro("segmento");
        $validate->required("assunto", $assunto)->max("assunto", $assunto, ModelCampanha::TAMANHO_ASSUNTO);
        $validate->required("mensagem", $mensagem)->max("mensagem", $mensagem, ModelCampanha::TAMANHO_MENSAGEM);
        if (!ModelCampanha::isSegmentoValido($segmento)) {
            $validate->addError("segmento", "Escolha o segmento.");
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $antes = $campanha->getRecorteAuditoria();
        $campanha->setAssunto($assunto)->setMensagem($mensagem)->setSegmento($segmento);
        $foraDoRascunho = false;
        $gravou = $this->emTransacao(function () use ($persistencia, $campanha, $id, $antes, &$foraDoRascunho) {
            if ($id === null) {
                $campanha->setIdUsuario($this->getIdUsuarioLogado());
                return $persistencia->insere($campanha) !== null
                    && $this->auditar(ModelAuditoria::CAMPANHA_SALVAR, ModelAuditoria::ENTIDADE_CAMPANHA, $campanha->getId(), null, $campanha->getRecorteAuditoria());
            }
            // A trava e a releitura impedem editar uma campanha que acabou de ser iniciada ou cancelada.
            $atual = $persistencia->bloquear($id);
            if ($atual === null) {
                return false;
            }
            if (!$atual->isRascunho()) {
                $foraDoRascunho = true;
                return false;
            }
            return $persistencia->altera($campanha)
                && $this->auditarAlteracao(ModelAuditoria::CAMPANHA_SALVAR, ModelAuditoria::ENTIDADE_CAMPANHA, $campanha->getId(), $antes, $campanha->getRecorteAuditoria());
        });
        if ($foraDoRascunho) {
            $this->responderErro(self::MENSAGEM_FORA_DO_RASCUNHO, HttpStatus::UNPROCESSABLE_ENTITY);
            return;
        }
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $this->responderPainel($campanha->getId(), $id === null);
    }

    /**
     * POST (painel): id. Rascunho vira "enviando" (a fila das tarefas registra os e-mails em lotes). 422 se não é rascunho ou se
     * o segmento não tem destinatário; 409 se mudou ao mesmo tempo. Auditado (campanha.iniciar).
     */
    public function iniciar() {
        $persistencia = new PersistenciaCampanha();
        $campanha = $this->buscar($persistencia, $this->getInteiro("id"));
        if ($campanha === null) {
            return;
        }
        if (!$campanha->isRascunho()) {
            $this->responderErro(self::MENSAGEM_NAO_INICIAVEL, HttpStatus::UNPROCESSABLE_ENTITY);
            return;
        }
        $persistenciaInscricao = new PersistenciaInscricao();
        $total = $persistenciaInscricao->contarDestinatarios($campanha->getSegmento());
        if ($total === null) {
            $this->responderErroInterno();
            return;
        }
        if ($total < 1) {
            $validate = new Validate();
            $validate->addError("segmento", self::MENSAGEM_SEM_DESTINATARIOS);
            $this->responderErroValidacao($validate);
            return;
        }

        $antes = $campanha->getRecorteSituacaoAuditoria();
        $mudou = false;
        $gravou = $this->emTransacao(function () use ($persistencia, $campanha, $antes, &$mudou) {
            if ($persistencia->bloquear($campanha->getId()) === null) {
                return false;
            }
            $linhas = $persistencia->iniciar($campanha->getId());
            if ($linhas === 0) {
                $mudou = true;
                return false;
            }
            $campanha->setSituacao(ModelCampanha::SITUACAO_ENVIANDO);
            return $linhas !== null
                && $this->auditar(ModelAuditoria::CAMPANHA_INICIAR, ModelAuditoria::ENTIDADE_CAMPANHA, $campanha->getId(), $antes, $campanha->getRecorteSituacaoAuditoria());
        });
        if ($mudou) {
            $this->responderErro(self::MENSAGEM_MUDOU, HttpStatus::CONFLICT);
            return;
        }
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $this->responderPainel($campanha->getId(), false);
    }

    /**
     * POST (painel): id. Rascunho ou enviando vira cancelada; o que já foi registrado fica. 422 se já concluída ou cancelada.
     * Auditado (campanha.cancelar).
     */
    public function cancelar() {
        $persistencia = new PersistenciaCampanha();
        $campanha = $this->buscar($persistencia, $this->getInteiro("id"));
        if ($campanha === null) {
            return;
        }
        $antes = $campanha->getRecorteSituacaoAuditoria();
        $encerrada = false;
        $gravou = $this->emTransacao(function () use ($persistencia, $campanha, $antes, &$encerrada) {
            if ($persistencia->bloquear($campanha->getId()) === null) {
                return false;
            }
            $linhas = $persistencia->cancelar($campanha->getId());
            if ($linhas === 0) {
                $encerrada = true;
                return false;
            }
            $campanha->setSituacao(ModelCampanha::SITUACAO_CANCELADA);
            return $linhas !== null
                && $this->auditar(ModelAuditoria::CAMPANHA_CANCELAR, ModelAuditoria::ENTIDADE_CAMPANHA, $campanha->getId(), $antes, $campanha->getRecorteSituacaoAuditoria());
        });
        if ($encerrada) {
            $this->responderErro(self::MENSAGEM_NAO_CANCELAVEL, HttpStatus::UNPROCESSABLE_ENTITY);
            return;
        }
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $this->responderPainel($campanha->getId(), false);
    }

    /**
     * A campanha pelo id; se não existe (ou o id é inválido) responde 404 e devolve null (erro no banco responde 500).
     */
    private function buscar($persistencia, $id) {
        $campanha = null;
        if ($id !== null) {
            $campanha = $persistencia->getById($id);
        }
        if ($campanha === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return null;
        }
        if ($campanha === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return null;
        }
        return $campanha;
    }

    /**
     * Responde com a campanha relida no formato do painel (201 no cadastro).
     */
    private function responderPainel($id, $criada) {
        $persistencia = new PersistenciaCampanha();
        $relida = $persistencia->getPainelPorId($id);
        if ($relida === null) {
            $this->responderErroInterno();
            return;
        }
        if ($criada) {
            $this->responderCriado($relida);
            return;
        }
        $this->responderSucesso($relida);
    }

}
