<?php

namespace Controller;

use Model\ModelAuditoria;
use Persistencia\PersistenciaAuditoria;
use Persistencia\PersistenciaUsuario;
use Utils\DateUtils;
use Utils\HttpStatus;
use Utils\Validate;

/**
 * API do painel para a auditoria (só leitura, só administrador): lista paginada no servidor com filtros, detalhe com o antes
 * e o depois e os autores para o filtro. Os registros são gravados pelos controllers das próprias ações (ControllerPadrao::auditar).
 * @author Walter Felipe Bachmann
 * @since 09/11/2026
 */
class ControllerAuditoria extends ControllerPadrao {

    const MENSAGEM_NAO_ENCONTRADO = "Registro de auditoria não encontrado.";
    const MENSAGEM_PERIODO = "A data final não pode ser anterior à inicial.";
    const MENSAGEM_DATA = "Informe a data no formato AAAA-MM-DD.";
    const AUTOR_SISTEMA = "sistema";

    /**
     * GET: paginado no servidor (pagina, por_pagina, busca, ordem, direcao: ver lerPagina) e, sem ordem pedida, do mais novo
     * para o mais antigo. Filtros: acao (uma de ModelAuditoria::ACOES), autor (id do usuário ou "sistema") e o período de/ate
     * (AAAA-MM-DD, ate inclusive). A lista não leva o antes e o depois (só o detalhe).
     */
    public function listar() {
        $pagina = $this->lerPagina(PersistenciaAuditoria::ORDENS);
        if ($pagina === null) {
            return;
        }
        $validate = new Validate();
        $acao = $this->getQueryTexto("acao");
        if ($acao !== null && !ModelAuditoria::isAcaoValida($acao)) {
            $validate->addError("acao", "Ação inválida.");
        }
        $autor = $this->lerAutor($validate);
        $de = $this->lerData("de", $validate);
        $ate = $this->lerData("ate", $validate);
        if ($de !== null && $ate !== null && $de > $ate) {
            $validate->addError("ate", self::MENSAGEM_PERIODO);
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaAuditoria();
        $registros = $persistencia->getPagina($acao, $autor, $de, $ate, $pagina);
        if ($registros === null) {
            $this->responderErroInterno();
            return;
        }
        foreach ($registros as $registro) {
            $registro->setResumido(true);
        }
        $this->responderPagina($registros, $pagina);
    }

    /**
     * GET ?id=N: o registro com o antes e o depois (objetos campo => valor).
     */
    public function detalhe() {
        $id = $this->getQueryInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
            return;
        }
        $persistencia = new PersistenciaAuditoria();
        $registro = $persistencia->getDetalhe($id);
        if ($registro === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($registro === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
            return;
        }
        $this->responderSucesso($registro);
    }

    /**
     * GET: os usuários que já têm registros, para o filtro de autor (o "Sistema" é uma opção fixa da tela).
     */
    public function autores() {
        $persistencia = new PersistenciaUsuario();
        $autores = $persistencia->getAutoresDaAuditoria();
        if ($autores === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($autores);
    }

    /**
     * Autor do filtro (query "autor"): "sistema" vira 0 e um número é o id do usuário; outro valor vira erro no Validate.
     */
    private function lerAutor($validate) {
        $texto = $this->getQueryTexto("autor");
        if ($texto === null) {
            return null;
        }
        if ($texto === self::AUTOR_SISTEMA) {
            return 0;
        }
        if (ctype_digit($texto) && strlen($texto) <= 9 && (int) $texto > 0) {
            return (int) $texto;
        }
        $validate->addError("autor", "Autor inválido.");
        return null;
    }

    /**
     * Data do filtro (query "de" ou "ate", AAAA-MM-DD); data inexistente ou em outro formato vira erro no Validate.
     */
    private function lerData($nome, $validate) {
        $texto = $this->getQueryTexto($nome);
        if ($texto === null) {
            return null;
        }
        if (!DateUtils::isDataValida($texto)) {
            $validate->addError($nome, self::MENSAGEM_DATA);
            return null;
        }
        return $texto;
    }

}
