<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Chamado de atendimento do cliente (E58): protocolo (recibo), assunto, categoria, pedido opcional e as mensagens. A loja tem 5
 * dias corridos para responder, contados da última mensagem do cliente (prazo_em; Decreto 7.962/2013, art. 4º, V). A situação e
 * o prazo mudam só por UPDATE condicional da persistência.
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class ModelChamado implements JsonSerializable {

    const SITUACAO_AGUARDANDO_LOJA = 1;
    const SITUACAO_RESPONDIDO = 2;
    const SITUACAO_ENCERRADO = 3;
    const SITUACOES = [
        self::SITUACAO_AGUARDANDO_LOJA => "Aguardando a loja",
        self::SITUACAO_RESPONDIDO => "Respondido",
        self::SITUACAO_ENCERRADO => "Encerrado"
    ];
    const CATEGORIAS = [
        1 => "Pedido e entrega",
        2 => "Troca e devolução",
        3 => "Produto",
        4 => "Pagamento",
        5 => "Outro"
    ];
    const TAMANHO_ASSUNTO = 150;
    const TAMANHO_PROTOCOLO = 10;
    const ALFABETO_PROTOCOLO = "ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789";
    const PRAZO_RESPOSTA_DIAS = 5;
    const DIAS_REABRIR = 7;
    const LIMITE_ABERTOS = 5;
    const LIMITE_MENSAGENS_CLIENTE = 20;
    const ROTA_CHAMADO = "/conta/atendimento?id=";

    private $id;
    private $idUsuario;
    private $idPedido;
    private $protocolo;
    private $assunto;
    private $categoria;
    private $situacao = self::SITUACAO_AGUARDANDO_LOJA;
    private $prazoEm;
    private $respondidoEm;
    private $encerradoEm;
    private $criadoEm;
    private $atualizadoEm;
    private $ultimaAtividade;
    private $mensagens;
    private $cliente;
    private $email;
    private $painel = false;

    /** Id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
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

    /** Id do pedido. */
    public function getIdPedido() {
        return $this->idPedido;
    }

    /** Define o id do pedido. */
    public function setIdPedido($idPedido) {
        $this->idPedido = $idPedido;
        return $this;
    }

    /** Protocolo, usado como recibo. */
    public function getProtocolo() {
        return $this->protocolo;
    }

    /** Define o protocolo. */
    public function setProtocolo($protocolo) {
        $this->protocolo = $protocolo;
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

    /** Categoria. */
    public function getCategoria() {
        return $this->categoria;
    }

    /** Define a categoria. */
    public function setCategoria($categoria) {
        $this->categoria = $categoria;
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

    /** Data limite para a resposta da loja. */
    public function getPrazoEm() {
        return $this->prazoEm;
    }

    /** Define o prazo de resposta. */
    public function setPrazoEm($prazoEm) {
        $this->prazoEm = $prazoEm;
        return $this;
    }

    /** Data e hora da resposta. */
    public function getRespondidoEm() {
        return $this->respondidoEm;
    }

    /** Define a data da resposta. */
    public function setRespondidoEm($respondidoEm) {
        $this->respondidoEm = $respondidoEm;
        return $this;
    }

    /** Data e hora de encerramento. */
    public function getEncerradoEm() {
        return $this->encerradoEm;
    }

    /** Define a data de encerramento. */
    public function setEncerradoEm($encerradoEm) {
        $this->encerradoEm = $encerradoEm;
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

    /** Data e hora da última mensagem. */
    public function getUltimaAtividade() {
        return $this->ultimaAtividade;
    }

    /** Define a data da última atividade. */
    public function setUltimaAtividade($ultimaAtividade) {
        $this->ultimaAtividade = $ultimaAtividade;
        return $this;
    }

    /** Mensagens. */
    public function getMensagens() {
        return $this->mensagens;
    }

    /** Define as mensagens. */
    public function setMensagens($mensagens) {
        $this->mensagens = $mensagens;
        return $this;
    }

    /** Cliente. */
    public function getCliente() {
        return $this->cliente;
    }

    /** Define o cliente. */
    public function setCliente($cliente) {
        $this->cliente = $cliente;
        return $this;
    }

    /** E-mail. */
    public function getEmail() {
        return $this->email;
    }

    /** Define o e-mail. */
    public function setEmail($email) {
        $this->email = $email;
        return $this;
    }

    /** Liga o formato de saída do painel. */
    public function setPainel($painel) {
        $this->painel = (bool) $painel;
        return $this;
    }

    /** Esperando resposta da loja. */
    public function isAguardandoLoja() {
        return (int) $this->situacao === self::SITUACAO_AGUARDANDO_LOJA;
    }

    /**
     * Aguardando a loja com o prazo de resposta já passado.
     */
    public function isVencido() {
        if (!$this->isAguardandoLoja() || $this->prazoEm === null) {
            return false;
        }
        $tempo = strtotime((string) $this->prazoEm);
        return $tempo !== false && $tempo < time();
    }

    /**
     * Dias de calendário até o dia do prazo (0 = vence hoje, 1 = amanhã, negativo = vencido); null fora de "aguardando a loja".
     */
    public function getDiasRestantes() {
        if (!$this->isAguardandoLoja() || $this->prazoEm === null) {
            return null;
        }
        $prazo = strtotime(substr((string) $this->prazoEm, 0, 10));
        $hoje = strtotime(date("Y-m-d"));
        if ($prazo === false || $hoje === false) {
            return null;
        }
        return (int) round(($prazo - $hoje) / 86400);
    }

    /** Chamado encerrado. */
    public function isEncerrado() {
        return (int) $this->situacao === self::SITUACAO_ENCERRADO;
    }

    /**
     * Encerrado há mais de 7 dias não reabre por mensagem: o cliente abre outro chamado.
     */
    public function isReabrivel() {
        if (!$this->isEncerrado()) {
            return true;
        }
        $tempo = strtotime((string) $this->encerradoEm);
        if ($tempo === false) {
            return false;
        }
        return $tempo >= time() - self::DIAS_REABRIR * 86400;
    }

    /** Confere se a categoria é uma das permitidas. */
    public static function isCategoriaValida($categoria) {
        return is_int($categoria) && isset(self::CATEGORIAS[$categoria]);
    }

    /**
     * Protocolo de 10 caracteres A-Z e 0-9, não sequencial.
     */
    public static function gerarProtocolo() {
        $protocolo = "";
        $ultimo = strlen(self::ALFABETO_PROTOCOLO) - 1;
        for ($posicao = 0; $posicao < self::TAMANHO_PROTOCOLO; $posicao++) {
            $protocolo .= self::ALFABETO_PROTOCOLO[random_int(0, $ultimo)];
        }
        return $protocolo;
    }

    /** Texto da situação; null se desconhecida. */
    public function getSituacaoDescricao() {
        if (isset(self::SITUACOES[(int) $this->situacao])) {
            return self::SITUACOES[(int) $this->situacao];
        }
        return null;
    }

    /** Texto da categoria; null se desconhecida. */
    public function getCategoriaDescricao() {
        if (isset(self::CATEGORIAS[(int) $this->categoria])) {
            return self::CATEGORIAS[(int) $this->categoria];
        }
        return null;
    }

    /**
     * Resumido (lista): sem mensagens. O detalhe leva as mensagens em ordem cronológica. O prazo só sai enquanto aguarda a loja. No painel (setPainel) leva também o cliente (nome e e-mail, nunca CPF), vencido e diasRestantes.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $json = [
            "id" => (int) $this->id,
            "protocolo" => $this->protocolo,
            "assunto" => $this->assunto,
            "categoria" => (int) $this->categoria,
            "categoriaDescricao" => $this->getCategoriaDescricao(),
            "situacao" => (int) $this->situacao,
            "situacaoDescricao" => $this->getSituacaoDescricao(),
            "idPedido" => $this->idPedido,
            "prazoEm" => $this->prazoEm,
            "respondidoEm" => $this->respondidoEm,
            "encerradoEm" => $this->encerradoEm,
            "criadoEm" => $this->criadoEm,
            "ultimaAtividade" => $this->ultimaAtividade
        ];
        if ($this->idPedido !== null) {
            $json["idPedido"] = (int) $this->idPedido;
        }
        if ($this->mensagens !== null) {
            $json["mensagens"] = $this->mensagens;
        }
        if ($this->painel) {
            $json["cliente"] = $this->cliente;
            $json["email"] = $this->email;
            $json["vencido"] = $this->isVencido();
            $json["diasRestantes"] = $this->getDiasRestantes();
        }
        return $json;
    }

}
