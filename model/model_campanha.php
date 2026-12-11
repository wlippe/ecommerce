<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Campanha de e-mail (E56): assunto e mensagem em texto puro para um segmento (inscritos, inativos ou recorrentes). Só envia para
 * quem tem a inscrição da newsletter confirmada. Nasce rascunho; iniciar leva a "enviando" e a fila das tarefas registra os e-mails
 * em lotes até concluir. enviados, falhas e autor não são colunas (vêm da lista do painel).
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class ModelCampanha implements JsonSerializable {

    const SEGMENTO_INSCRITOS = 1;
    const SEGMENTO_INATIVOS = 2;
    const SEGMENTO_RECORRENTES = 3;
    const SEGMENTOS = [
        self::SEGMENTO_INSCRITOS => "Todos os inscritos",
        self::SEGMENTO_INATIVOS => "Clientes inativos",
        self::SEGMENTO_RECORRENTES => "Clientes recorrentes"
    ];
    const SITUACAO_RASCUNHO = 1;
    const SITUACAO_ENVIANDO = 2;
    const SITUACAO_CONCLUIDA = 3;
    const SITUACAO_CANCELADA = 4;
    const SITUACOES = [
        self::SITUACAO_RASCUNHO => "Rascunho",
        self::SITUACAO_ENVIANDO => "Enviando",
        self::SITUACAO_CONCLUIDA => "Concluída",
        self::SITUACAO_CANCELADA => "Cancelada"
    ];
    const TAMANHO_ASSUNTO = 150;
    const TAMANHO_MENSAGEM = 10000;
    // Dias sem comprar para o segmento de inativos e pedidos pagos mínimos para o de recorrentes.
    const DIAS_INATIVO = 90;
    const PEDIDOS_RECORRENTE = 2;

    private $id;
    private $assunto;
    private $mensagem;
    private $segmento = self::SEGMENTO_INSCRITOS;
    private $situacao = self::SITUACAO_RASCUNHO;
    private $idUsuario;
    private $destinatarios = 0;
    private $iniciadaEm;
    private $concluidaEm;
    private $criadoEm;
    private $atualizadoEm;
    private $enviados;
    private $falhas;
    private $autor;

    /** Id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Assunto. */
    public function getAssunto() {
        return $this->assunto;
    }

    /** Define o assunto. */
    public function setAssunto($assunto) {
        $this->assunto = $assunto;
        return $this;
    }

    /** Mensagem. */
    public function getMensagem() {
        return $this->mensagem;
    }

    /** Define a mensagem. */
    public function setMensagem($mensagem) {
        $this->mensagem = $mensagem;
        return $this;
    }

    /** Segmento. */
    public function getSegmento() {
        return $this->segmento;
    }

    /** Define o segmento. */
    public function setSegmento($segmento) {
        $this->segmento = $segmento;
        return $this;
    }

    /** Situação (SITUACAO_*). */
    public function getSituacao() {
        return $this->situacao;
    }

    /** Define a situação (SITUACAO_*). */
    public function setSituacao($situacao) {
        $this->situacao = $situacao;
        return $this;
    }

    /** Id do usuário. */
    public function getIdUsuario() {
        return $this->idUsuario;
    }

    /** Define o id do usuário. */
    public function setIdUsuario($idUsuario) {
        $this->idUsuario = $idUsuario;
        return $this;
    }

    /** Destinatários. */
    public function getDestinatarios() {
        return $this->destinatarios;
    }

    /** Define os destinatários. */
    public function setDestinatarios($destinatarios) {
        $this->destinatarios = $destinatarios;
        return $this;
    }

    /** Data e hora de início do envio. */
    public function getIniciadaEm() {
        return $this->iniciadaEm;
    }

    /** Define a data de início do envio. */
    public function setIniciadaEm($iniciadaEm) {
        $this->iniciadaEm = $iniciadaEm;
        return $this;
    }

    /** Data e hora de conclusão. */
    public function getConcluidaEm() {
        return $this->concluidaEm;
    }

    /** Define a data de conclusão. */
    public function setConcluidaEm($concluidaEm) {
        $this->concluidaEm = $concluidaEm;
        return $this;
    }

    /** Data e hora de criação. */
    public function getCriadoEm() {
        return $this->criadoEm;
    }

    /** Define a data de criação. */
    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /** Data e hora da última atualização. */
    public function getAtualizadoEm() {
        return $this->atualizadoEm;
    }

    /** Define a data de atualização. */
    public function setAtualizadoEm($atualizadoEm) {
        $this->atualizadoEm = $atualizadoEm;
        return $this;
    }

    /** Enviados. */
    public function getEnviados() {
        return $this->enviados;
    }

    /** Define os enviados. */
    public function setEnviados($enviados) {
        $this->enviados = $enviados;
        return $this;
    }

    /** Falhas. */
    public function getFalhas() {
        return $this->falhas;
    }

    /** Define as falhas. */
    public function setFalhas($falhas) {
        $this->falhas = $falhas;
        return $this;
    }

    /** Autor. */
    public function getAutor() {
        return $this->autor;
    }

    /** Define o autor. */
    public function setAutor($autor) {
        $this->autor = $autor;
        return $this;
    }

    /** Campanha ainda em edição. */
    public function isRascunho() {
        return (int) $this->situacao === self::SITUACAO_RASCUNHO;
    }

    /** Campanha com envio em andamento. */
    public function isEnviando() {
        return (int) $this->situacao === self::SITUACAO_ENVIANDO;
    }

    /** Confere se o segmento é um dos permitidos. */
    public static function isSegmentoValido($segmento) {
        return is_int($segmento) && isset(self::SEGMENTOS[$segmento]);
    }

    /** Texto do segmento; null se desconhecido. */
    public function getSegmentoDescricao() {
        if (isset(self::SEGMENTOS[(int) $this->segmento])) {
            return self::SEGMENTOS[(int) $this->segmento];
        }
        return null;
    }

    /** Texto da situação; null se desconhecida. */
    public function getSituacaoDescricao() {
        if (isset(self::SITUACOES[(int) $this->situacao])) {
            return self::SITUACOES[(int) $this->situacao];
        }
        return null;
    }

    /**
     * Recorte da auditoria do salvar: assunto, segmento e o tamanho da mensagem (nunca o texto inteiro).
     */
    public function getRecorteAuditoria() {
        return [
            "assunto" => $this->assunto,
            "segmento" => $this->getSegmentoDescricao(),
            "tamanhoMensagem" => mb_strlen((string) $this->mensagem)
        ];
    }

    /**
     * Recorte da auditoria de iniciar e cancelar: só a situação.
     */
    public function getRecorteSituacaoAuditoria() {
        return ["situacao" => $this->getSituacaoDescricao()];
    }

    /** Formato da API da campanha. */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "assunto" => $this->assunto,
            "mensagem" => $this->mensagem,
            "segmento" => (int) $this->segmento,
            "segmentoDescricao" => $this->getSegmentoDescricao(),
            "situacao" => (int) $this->situacao,
            "situacaoDescricao" => $this->getSituacaoDescricao(),
            "destinatarios" => (int) $this->destinatarios,
            "enviados" => (int) $this->enviados,
            "falhas" => (int) $this->falhas,
            "autor" => $this->autor,
            "iniciadaEm" => $this->iniciadaEm,
            "concluidaEm" => $this->concluidaEm,
            "criadoEm" => $this->criadoEm,
            "atualizadoEm" => $this->atualizadoEm
        ];
    }

}
