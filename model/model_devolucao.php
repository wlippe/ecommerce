<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Dinheiro;

/**
 * Devolução ou troca de um pedido (E45; nasceu como o arrependimento do CDC art. 49): uma por pedido, com o protocolo que o
 * cliente guarda como recibo. Arrependimento: 7 dias da entrega (art. 49); defeito: 90 dias da entrega (art. 26, II); tamanho e
 * outro: 7 dias. Solicitada pelo cliente, recebida (o item chegou à loja) e concluída (itens avaliados) ou recusada (com
 * justificativa) pelo painel; na troca, depois de concluída o painel cria o pedido de troca (situação 5). Sem itens em
 * solicitacao (devolução da E15) vale o pedido todo. A situação só muda por transição condicional da persistência. A observação é a justificativa da recusa (o cliente
 * vê) ou o resumo da avaliação (só o painel vê).
 * @author Walter Felipe Bachmann
 * @since 09/11/2026
 */
class ModelDevolucao implements JsonSerializable {

    const SITUACAO_SOLICITADA = 1;
    const SITUACAO_RECEBIDA = 2;
    const SITUACAO_CONCLUIDA = 3;
    const SITUACAO_RECUSADA = 4;
    const SITUACAO_TROCADA = 5;
    const TIPO_DEVOLUCAO = 1;
    const TIPO_TROCA = 2;
    const TIPOS = [
        self::TIPO_DEVOLUCAO => "Devolução",
        self::TIPO_TROCA => "Troca"
    ];
    const CATEGORIA_ARREPENDIMENTO = 1;
    const CATEGORIA_DEFEITO = 2;
    const CATEGORIA_TAMANHO = 3;
    const CATEGORIA_OUTRO = 4;
    const CATEGORIAS = [
        self::CATEGORIA_ARREPENDIMENTO => "Arrependimento",
        self::CATEGORIA_DEFEITO => "Defeito",
        self::CATEGORIA_TAMANHO => "Tamanho",
        self::CATEGORIA_OUTRO => "Outro motivo"
    ];
    const ESTORNO_SOLICITANDO = 1;
    const ESTORNO_ESTORNADO = 2;
    const ESTORNO_FALHA = 3;
    const MAXIMO_FOTOS = 3;
    const SITUACOES = [
        self::SITUACAO_SOLICITADA => "Solicitada",
        self::SITUACAO_RECEBIDA => "Recebida na loja",
        self::SITUACAO_CONCLUIDA => "Concluída",
        self::SITUACAO_RECUSADA => "Recusada",
        self::SITUACAO_TROCADA => "Troca criada"
    ];
    const TAMANHO_MOTIVO = 500;
    const TAMANHO_OBSERVACAO = 500;
    // Nota livre do administrador na avaliação (soma ao resumo, dentro dos 500 da observação).
    const TAMANHO_NOTA_AVALIACAO = 300;
    const TAMANHO_PROTOCOLO = 10;
    // Dias corridos do arrependimento, contados da entrega (CDC art. 49).
    const PRAZO_DIAS = 7;
    // Dias corridos do defeito, contados da entrega (CDC art. 26, II: produto durável).
    const PRAZO_DEFEITO_DIAS = 90;
    const ALFABETO_PROTOCOLO = "ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789";

    private $id;
    private $idPedido;
    private $idUsuario;
    private $protocolo;
    private $tipo = self::TIPO_DEVOLUCAO;
    private $categoria = self::CATEGORIA_ARREPENDIMENTO;
    private $motivo;
    private $situacao = self::SITUACAO_SOLICITADA;
    private $observacao;
    // Valor a devolver (calculado na avaliação), o já devolvido e a situação do estorno; só mudam pela persistência.
    private $valorEstornar;
    private $valorEstornado = "0.00";
    private $estorno;
    private $criadoEm;
    private $atualizadoEm;
    // Painel: mostra também a observação da avaliação (o cliente só vê a justificativa da recusa).
    private $interno = false;
    // Relacionamentos (não são colunas): itens pedidos, fotos e o id do pedido de troca.
    private $solicitacoes = null;
    private $fotos = null;
    private $idTroca = null;

    /** Id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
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

    /** Id do usuário. */
    public function getIdUsuario() {
        return $this->idUsuario;
    }

    /** Define o id do usuário. */
    public function setIdUsuario($idUsuario) {
        $this->idUsuario = $idUsuario;
        return $this;
    }

    /** Protocolo, recibo do cliente. */
    public function getProtocolo() {
        return $this->protocolo;
    }

    /** Define o protocolo. */
    public function setProtocolo($protocolo) {
        $this->protocolo = $protocolo;
        return $this;
    }

    /** Motivo informado pelo cliente. */
    public function getMotivo() {
        return $this->motivo;
    }

    /** Define o motivo do cliente. */
    public function setMotivo($motivo) {
        $this->motivo = $motivo;
        return $this;
    }

    /** Situação da devolução (SITUACAO_*). */
    public function getSituacao() {
        return $this->situacao;
    }

    /** Define a situação da devolução. */
    public function setSituacao($situacao) {
        $this->situacao = $situacao;
        return $this;
    }

    /** Tipo, devolução ou troca (TIPO_*). */
    public function getTipo() {
        return $this->tipo;
    }

    /** Define o tipo (devolução ou troca). */
    public function setTipo($tipo) {
        $this->tipo = $tipo;
        return $this;
    }

    /** Categoria da solicitação (CATEGORIA_*). */
    public function getCategoria() {
        return $this->categoria;
    }

    /** Define a categoria do pedido. */
    public function setCategoria($categoria) {
        $this->categoria = $categoria;
        return $this;
    }

    /** Valor a estornar em reais, calculado na avaliação. */
    public function getValorEstornar() {
        return $this->valorEstornar;
    }

    /** Define o valor a estornar. */
    public function setValorEstornar($valorEstornar) {
        $this->valorEstornar = $valorEstornar;
        return $this;
    }

    /** Valor já estornado em reais. */
    public function getValorEstornado() {
        return $this->valorEstornado;
    }

    /** Define o valor já estornado. */
    public function setValorEstornado($valorEstornado) {
        $this->valorEstornado = $valorEstornado;
        return $this;
    }

    /** Situação do estorno. */
    public function getEstorno() {
        return $this->estorno;
    }

    /** Define a situação do estorno. */
    public function setEstorno($estorno) {
        $this->estorno = $estorno;
        return $this;
    }

    /** Itens solicitados (não é coluna). */
    public function getSolicitacoes() {
        return $this->solicitacoes;
    }

    /** Define os itens solicitados. */
    public function setSolicitacoes($solicitacoes) {
        $this->solicitacoes = $solicitacoes;
        return $this;
    }

    /** Fotos anexadas (não é coluna). */
    public function getFotos() {
        return $this->fotos;
    }

    /** Define as fotos. */
    public function setFotos($fotos) {
        $this->fotos = $fotos;
        return $this;
    }

    /** Id do pedido de troca, se houver. */
    public function getIdTroca() {
        return $this->idTroca;
    }

    /** Define o id do pedido de troca. */
    public function setIdTroca($idTroca) {
        $this->idTroca = $idTroca;
        return $this;
    }

    /** Justificativa da recusa ou resumo da avaliação. */
    public function getObservacao() {
        return $this->observacao;
    }

    /** Define a observação da loja. */
    public function setObservacao($observacao) {
        $this->observacao = $observacao;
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

    /** Indica se o formato inclui dados internos da loja. */
    public function isInterno() {
        return $this->interno;
    }

    /** Define se é interno. */
    public function setInterno($interno) {
        $this->interno = $interno;
        return $this;
    }

    /** Devolução solicitada pelo cliente. */
    public function isSolicitada() {
        return (int) $this->situacao === self::SITUACAO_SOLICITADA;
    }

    /** Itens já recebidos pela loja. */
    public function isRecebida() {
        return (int) $this->situacao === self::SITUACAO_RECEBIDA;
    }

    /** Avaliação concluída. */
    public function isConcluida() {
        return (int) $this->situacao === self::SITUACAO_CONCLUIDA;
    }

    /** Solicitação do tipo troca. */
    public function isTroca() {
        return (int) $this->tipo === self::TIPO_TROCA;
    }

    /**
     * Devolução do fluxo novo (E45): tem itens pedidos em solicitacao. Sem eles (E15) vale o pedido todo.
     */
    public function isPorItem() {
        return !empty($this->solicitacoes);
    }

    /**
     * Dias do prazo desta devolução, contados da entrega: 90 no defeito (art. 26), 7 nos demais.
     */
    public function getPrazoDias() {
        return self::getPrazoDiasDaCategoria($this->categoria);
    }

    /** Prazo em dias da categoria: defeito tem o prazo maior. */
    public static function getPrazoDiasDaCategoria($categoria) {
        if ((int) $categoria === self::CATEGORIA_DEFEITO) {
            return self::PRAZO_DEFEITO_DIAS;
        }
        return self::PRAZO_DIAS;
    }

    /**
     * Unidades aceitas na avaliação, somando os itens (0 sem avaliação ou sem itens).
     */
    public function getAceitasTotal() {
        $total = 0;
        foreach ((array) $this->solicitacoes as $solicitacao) {
            $total += (int) $solicitacao->getAceita();
        }
        return $total;
    }

    /** Valor a estornar em centavos. */
    public function getValorEstornarCentavos() {
        return Dinheiro::paraCentavos($this->valorEstornar);
    }

    /** Valor já estornado em centavos. */
    public function getValorEstornadoCentavos() {
        return Dinheiro::paraCentavos($this->valorEstornado);
    }

    /** Texto do tipo; null se desconhecido. */
    public function getTipoDescricao() {
        if (isset(self::TIPOS[(int) $this->tipo])) {
            return self::TIPOS[(int) $this->tipo];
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

    /** Devolução recusada pela loja. */
    public function isRecusada() {
        return (int) $this->situacao === self::SITUACAO_RECUSADA;
    }

    /**
     * Em andamento (solicitada ou recebida): ainda pede ação da loja.
     */
    public function isAberta() {
        return $this->isSolicitada() || $this->isRecebida();
    }

    /** Texto da situação; null se desconhecida. */
    public function getSituacaoDescricao() {
        if (isset(self::SITUACOES[(int) $this->situacao])) {
            return self::SITUACOES[(int) $this->situacao];
        }
        return null;
    }

    /**
     * Protocolo novo de 10 caracteres (A-Z e 0-9) sorteado com random_int; o banco garante que não se repete (UNIQUE).
     */
    public static function gerarProtocolo() {
        $protocolo = "";
        $ultimo = strlen(self::ALFABETO_PROTOCOLO) - 1;
        for ($posicao = 0; $posicao < self::TAMANHO_PROTOCOLO; $posicao++) {
            $protocolo .= self::ALFABETO_PROTOCOLO[random_int(0, $ultimo)];
        }
        return $protocolo;
    }

    /**
     * Resumo da avaliação dos itens para a linha do tempo: "2 voltaram ao estoque, 1 avariado".
     */
    public static function descreverAvaliacao($voltaram, $avariados) {
        $texto = (int) $voltaram . " voltaram ao estoque";
        if ((int) $voltaram === 1) {
            $texto = "1 voltou ao estoque";
        }
        if ((int) $avariados === 1) {
            return $texto . ", 1 avariado";
        }
        return $texto . ", " . (int) $avariados . " avariados";
    }

    /**
     * Recorte para a auditoria (mapa campo => valor): situação e a observação da loja (resumo da avaliação ou justificativa).
     * Nunca o motivo do cliente.
     */
    public function getRecorteAuditoria() {
        return [
            "tipo" => $this->getTipoDescricao(),
            "situacao" => $this->getSituacaoDescricao(),
            "observacao" => $this->observacao,
            "valorEstornar" => $this->valorEstornar,
            "valorEstornado" => $this->valorEstornado,
            "estorno" => $this->getEstornoDescricao(),
            "troca" => $this->idTroca
        ];
    }

    /** Valor em reais para o JSON; null se não definido. */
    private function getValorJson($valor) {
        if ($valor === null) {
            return null;
        }
        return Dinheiro::paraDecimal(Dinheiro::paraCentavos($valor));
    }

    /** Texto da situação do estorno; null sem estorno. */
    public function getEstornoDescricao() {
        if ($this->estorno === null) {
            return null;
        }
        if ((int) $this->estorno === self::ESTORNO_ESTORNADO) {
            return "Estornado";
        }
        if ((int) $this->estorno === self::ESTORNO_FALHA) {
            return "Falha";
        }
        return "Solicitado";
    }

    /** Situação do estorno como inteiro; null sem estorno. */
    private function getEstornoJson() {
        if ($this->estorno === null) {
            return null;
        }
        return (int) $this->estorno;
    }

    /**
     * Formato da API: o recibo (protocolo, situação, motivo e datas). A observação sai só na recusa (a justificativa) ou no painel.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $json = [
            "id" => (int) $this->id,
            "protocolo" => $this->protocolo,
            "situacao" => (int) $this->situacao,
            "situacaoDescricao" => $this->getSituacaoDescricao(),
            "tipo" => (int) $this->tipo,
            "tipoDescricao" => $this->getTipoDescricao(),
            "categoria" => (int) $this->categoria,
            "categoriaDescricao" => $this->getCategoriaDescricao(),
            "prazoDias" => $this->getPrazoDias(),
            "motivo" => $this->motivo,
            "valorEstornar" => $this->getValorJson($this->valorEstornar),
            "valorEstornado" => $this->getValorJson($this->valorEstornado),
            "estorno" => $this->getEstornoJson(),
            "idTroca" => $this->idTroca,
            "criadoEm" => $this->criadoEm,
            "atualizadoEm" => $this->atualizadoEm
        ];
        if ($this->solicitacoes !== null) {
            $json["solicitacoes"] = $this->solicitacoes;
        }
        if ($this->fotos !== null) {
            $json["fotos"] = $this->fotos;
        }
        if ($this->interno || $this->isRecusada()) {
            $json["observacao"] = $this->observacao;
        }
        return $json;
    }

}
