<?php

namespace Controller;

use Model\ModelAuditoria;
use Model\ModelIncidente;
use Persistencia\PersistenciaIncidente;
use Utils\DateUtils;
use Utils\Validate;

/**
 * API do painel para os incidentes de segurança (LGPD): listar paginado no servidor e salvar (sem id cadastra; com id altera o
 * próprio registro). Não há exclusão. A gravação entra na auditoria só com as datas (nunca os textos).
 * @author Walter Felipe Bachmann
 * @since 28/11/2026
 */
class ControllerIncidente extends ControllerPadrao {

    const MENSAGEM_NAO_ENCONTRADO = "Incidente não encontrado.";

    /**
     * GET: paginado no servidor (pagina, por_pagina, busca, ordem, direcao: ver lerPagina), do mais recente ao mais antigo.
     */
    public function listar() {
        $pagina = $this->lerPagina(PersistenciaIncidente::ORDENS);
        if ($pagina === null) {
            return;
        }
        $persistencia = new PersistenciaIncidente();
        $incidentes = $persistencia->getPagina($pagina);
        if ($incidentes === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderPagina($incidentes, $pagina);
    }

    /**
     * POST: id?, ocorrido_em ("AAAA-MM-DD HH:MM", não no futuro), descricao, dados, medidas, anpd_em? e titulares_em? (AAAA-MM-DD).
     */
    public function salvar() {
        $id = $this->getInteiro("id");
        $persistencia = new PersistenciaIncidente();
        $incidente = new ModelIncidente();
        if ($id !== null) {
            $incidente = $persistencia->getById($id);
            if ($incidente === null && $persistencia->isErro()) {
                $this->responderErroInterno();
                return;
            }
            if ($incidente === null) {
                $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
                return;
            }
        }

        $ocorridoEm = $this->getTexto("ocorrido_em");
        $descricao = $this->quebrasLf($this->getTexto("descricao"));
        $dados = $this->quebrasLf($this->getTexto("dados"));
        $medidas = $this->quebrasLf($this->getTexto("medidas"));
        $anpdEm = $this->getTexto("anpd_em");
        $titularesEm = $this->getTexto("titulares_em");

        $validate = new Validate();
        $validate->required("ocorrido_em", $ocorridoEm);
        if ($ocorridoEm !== null) {
            if (!DateUtils::isDataHoraValida($ocorridoEm)) {
                $validate->addError("ocorrido_em", "Informe a data e a hora no formato AAAA-MM-DD HH:MM.");
            } else if ($ocorridoEm > DateUtils::currentDateTime()) {
                $validate->addError("ocorrido_em", "A data do incidente não pode estar no futuro.");
            }
        }
        $validate->required("descricao", $descricao)->max("descricao", $descricao, ModelIncidente::TAMANHO_DESCRICAO);
        $validate->required("dados", $dados)->max("dados", $dados, ModelIncidente::TAMANHO_DADOS);
        $validate->required("medidas", $medidas)->max("medidas", $medidas, ModelIncidente::TAMANHO_MEDIDAS);
        $this->validarComunicacao("anpd_em", $anpdEm, $validate);
        $this->validarComunicacao("titulares_em", $titularesEm, $validate);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $antes = $incidente->getRecorteAuditoria();
        $incidente->setOcorridoEm($ocorridoEm . ":00");
        $incidente->setDescricao($descricao);
        $incidente->setDados($dados);
        $incidente->setMedidas($medidas);
        $incidente->setAnpdEm($anpdEm);
        $incidente->setTitularesEm($titularesEm);
        if ($id === null) {
            $incidente->setIdUsuario($this->getIdUsuarioLogado());
        }

        $gravou = $this->emTransacao(function () use ($persistencia, $incidente, $id, $antes) {
            if ($id === null) {
                return $persistencia->insere($incidente) !== null
                    && $this->auditar(ModelAuditoria::INCIDENTE_SALVAR, ModelAuditoria::ENTIDADE_INCIDENTE, $incidente->getId(), null, $incidente->getRecorteAuditoria());
            }
            return $persistencia->altera($incidente)
                && $this->auditarAlteracao(ModelAuditoria::INCIDENTE_SALVAR, ModelAuditoria::ENTIDADE_INCIDENTE, $incidente->getId(), $antes, $incidente->getRecorteAuditoria());
        });
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $salvo = $persistencia->getDetalhe($incidente->getId());
        if ($salvo === null) {
            $this->responderErroInterno();
            return;
        }
        if ($id === null) {
            $this->responderCriado($salvo);
            return;
        }
        $this->responderSucesso($salvo);
    }

    /**
     * Quebras de linha viram LF (a tela envia CRLF); null continua null.
     */
    private function quebrasLf($texto) {
        if ($texto === null) {
            return null;
        }
        return str_replace(["\r\n", "\r"], "\n", $texto);
    }

    /**
     * Data de comunicação opcional: AAAA-MM-DD real e não posterior a hoje.
     */
    private function validarComunicacao($campo, $data, $validate) {
        if ($data === null) {
            return;
        }
        if (!DateUtils::isDataValida($data)) {
            $validate->addError($campo, "Informe a data no formato AAAA-MM-DD.");
        } else if ($data > DateUtils::currentDate()) {
            $validate->addError($campo, "A data da comunicação não pode estar no futuro.");
        }
    }

}
