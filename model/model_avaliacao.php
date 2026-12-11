<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Avaliação de um item comprado (E54): nota de 1 a 5, comentário em texto puro, até 3 fotos e a moderação do painel (pendente,
 * aprovada ou recusada, com motivo). Só a aprovada é pública; a loja pode responder publicamente. produto, cor, tamanho, idPedido,
 * nome, email e excluido vêm do JOIN das consultas (não são colunas da avaliacao). O JSON tem três visões: a do cliente (padrão),
 * a pública e a do painel.
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class ModelAvaliacao implements JsonSerializable {

    const SITUACAO_PENDENTE = 1;
    const SITUACAO_APROVADA = 2;
    const SITUACAO_RECUSADA = 3;
    const SITUACOES = [
        self::SITUACAO_PENDENTE => "Em análise",
        self::SITUACAO_APROVADA => "Publicada",
        self::SITUACAO_RECUSADA => "Recusada"
    ];
    const NOTA_MINIMA = 1;
    const NOTA_MAXIMA = 5;
    const TAMANHO_COMENTARIO = 1000;
    const TAMANHO_MOTIVO = 300;
    const TAMANHO_RESPOSTA = 1000;
    const MAXIMO_FOTOS = 3;
    const POR_PAGINA_PUBLICA = 10;
    const MAXIMO_JSON_LD = 5;
    const AUTOR_ANONIMO = "Cliente";
    const VISAO_CLIENTE = 1;
    const VISAO_PUBLICA = 2;
    const VISAO_PAINEL = 3;

    private $id;
    private $idItem;
    private $idProduto;
    private $idUsuario;
    private $nota;
    private $comentario;
    private $situacao = self::SITUACAO_PENDENTE;
    private $motivo;
    private $resposta;
    private $respondidoEm;
    private $moderadoEm;
    private $criadoEm;
    private $atualizadoEm;
    private $produto;
    private $cor;
    private $tamanho;
    private $idPedido;
    private $nome;
    private $email;
    private $excluido;
    private $fotos = [];
    private $visao = self::VISAO_CLIENTE;

    /** Id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Id do item do pedido. */
    public function getIdItem() {
        return $this->idItem;
    }

    /** Define o id do item do pedido. */
    public function setIdItem($idItem) {
        $this->idItem = $idItem;
        return $this;
    }

    /** Id do produto. */
    public function getIdProduto() {
        return $this->idProduto;
    }

    /** Define o id do produto. */
    public function setIdProduto($idProduto) {
        $this->idProduto = $idProduto;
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

    /** Nota. */
    public function getNota() {
        return $this->nota;
    }

    /** Define a nota. */
    public function setNota($nota) {
        $this->nota = $nota;
        return $this;
    }

    /** Comentário. */
    public function getComentario() {
        return $this->comentario;
    }

    /** Define o comentário. */
    public function setComentario($comentario) {
        $this->comentario = $comentario;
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

    /** Motivo. */
    public function getMotivo() {
        return $this->motivo;
    }

    /** Define o motivo. */
    public function setMotivo($motivo) {
        $this->motivo = $motivo;
        return $this;
    }

    /** Resposta. */
    public function getResposta() {
        return $this->resposta;
    }

    /** Define a resposta. */
    public function setResposta($resposta) {
        $this->resposta = $resposta;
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

    /** Data e hora da moderação. */
    public function getModeradoEm() {
        return $this->moderadoEm;
    }

    /** Define a data da moderação. */
    public function setModeradoEm($moderadoEm) {
        $this->moderadoEm = $moderadoEm;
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

    /** Produto. */
    public function getProduto() {
        return $this->produto;
    }

    /** Define o produto. */
    public function setProduto($produto) {
        $this->produto = $produto;
        return $this;
    }

    /** Cor. */
    public function getCor() {
        return $this->cor;
    }

    /** Define a cor. */
    public function setCor($cor) {
        $this->cor = $cor;
        return $this;
    }

    /** Tamanho. */
    public function getTamanho() {
        return $this->tamanho;
    }

    /** Define o tamanho. */
    public function setTamanho($tamanho) {
        $this->tamanho = $tamanho;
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

    /** Nome. */
    public function getNome() {
        return $this->nome;
    }

    /** Define o nome. */
    public function setNome($nome) {
        $this->nome = $nome;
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

    /** Data e hora de exclusão. */
    public function getExcluido() {
        return $this->excluido;
    }

    /** Define a data de exclusão. */
    public function setExcluido($excluido) {
        $this->excluido = $excluido;
        return $this;
    }

    /** Fotos anexadas. */
    public function getFotos() {
        return $this->fotos;
    }

    /** Define as fotos. */
    public function setFotos($fotos) {
        $this->fotos = $fotos;
        return $this;
    }

    /** Define a visão de saída (VISAO_*). */
    public function setVisao($visao) {
        $this->visao = $visao;
        return $this;
    }

    /** Aguardando moderação. */
    public function isPendente() {
        return (int) $this->situacao === self::SITUACAO_PENDENTE;
    }

    /** Aprovada e visível na loja. */
    public function isAprovada() {
        return (int) $this->situacao === self::SITUACAO_APROVADA;
    }

    /** Recusada na moderação. */
    public function isRecusada() {
        return (int) $this->situacao === self::SITUACAO_RECUSADA;
    }

    /** Nota inteira dentro do intervalo permitido. */
    public static function isNotaValida($nota) {
        return is_int($nota) && $nota >= self::NOTA_MINIMA && $nota <= self::NOTA_MAXIMA;
    }

    /** Texto da situação; vazio se desconhecida. */
    public function getSituacaoDescricao() {
        if (isset(self::SITUACOES[(int) $this->situacao])) {
            return self::SITUACOES[(int) $this->situacao];
        }
        return "";
    }

    /**
     * O autor só pode mudar a avaliação enquanto ela não foi publicada: pendente ou recusada (a edição volta para a análise).
     */
    public function isEditavel() {
        return !$this->isAprovada();
    }

    /**
     * Nome mostrado na loja: primeiro nome e a inicial do sobrenome ("Maria S."); conta excluída (anonimizada) ou sem nome = "Cliente".
     */
    public function getAutor() {
        if ($this->excluido !== null || $this->nome === null) {
            return self::AUTOR_ANONIMO;
        }
        $partes = preg_split("/\s+/u", trim((string) $this->nome), -1, PREG_SPLIT_NO_EMPTY);
        if ($partes === false || empty($partes)) {
            return self::AUTOR_ANONIMO;
        }
        $autor = $partes[0];
        if (count($partes) > 1) {
            $autor .= " " . mb_strtoupper(mb_substr($partes[count($partes) - 1], 0, 1, "UTF-8"), "UTF-8") . ".";
        }
        return $autor;
    }

    /**
     * Recorte da moderação para a auditoria (avaliacao.moderar): a situação por extenso e o motivo resumido (até 100 caracteres).
     * Nunca o comentário, o nome nem o e-mail do cliente.
     */
    public function getRecorteModeracaoAuditoria() {
        $motivo = null;
        if ($this->motivo !== null) {
            $motivo = mb_substr((string) $this->motivo, 0, 100, "UTF-8");
        }
        return ["situacao" => $this->getSituacaoDescricao(), "motivo" => $motivo];
    }

    /**
     * Recorte da resposta da loja para a auditoria (avaliacao.responder): só diz que a resposta foi alterada.
     */
    public function getRecorteRespostaAuditoria() {
        return ["resposta" => "alterada"];
    }

    /**
     * Formato da API conforme a visão: cliente (o autor), pública (só aprovadas, sem e-mail nem id do usuário) ou painel
     * (tudo, com produto, cliente e datas de moderação; nunca CPF).
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $resposta = $this->resposta;
        $respondidoEm = $this->respondidoEm;
        if ($resposta === null || $resposta === "") {
            $resposta = null;
            $respondidoEm = null;
        }
        if ($this->visao === self::VISAO_PUBLICA) {
            return [
                "id" => (int) $this->id,
                "autor" => $this->getAutor(),
                "nota" => (int) $this->nota,
                "comentario" => $this->comentario,
                "fotos" => $this->fotos,
                "resposta" => $resposta,
                "respondidoEm" => $respondidoEm,
                "criadoEm" => $this->criadoEm
            ];
        }
        $json = [
            "id" => (int) $this->id,
            "idItem" => (int) $this->idItem,
            "nota" => (int) $this->nota,
            "comentario" => $this->comentario,
            "situacao" => (int) $this->situacao,
            "situacaoDescricao" => $this->getSituacaoDescricao(),
            "motivo" => $this->motivo,
            "resposta" => $resposta,
            "respondidoEm" => $respondidoEm,
            "fotos" => $this->fotos,
            "criadoEm" => $this->criadoEm,
            "atualizadoEm" => $this->atualizadoEm
        ];
        if ($this->visao === self::VISAO_PAINEL) {
            $json["idProduto"] = (int) $this->idProduto;
            $json["produto"] = $this->produto;
            $json["cor"] = $this->cor;
            $json["tamanho"] = $this->tamanho;
            $json["idPedido"] = (int) $this->idPedido;
            $json["cliente"] = $this->nome;
            $json["email"] = $this->email;
            $json["moderadoEm"] = $this->moderadoEm;
            return $json;
        }
        // O cliente vê o motivo só da recusada e a resposta só da publicada.
        if (!$this->isRecusada()) {
            $json["motivo"] = null;
        }
        if (!$this->isAprovada()) {
            $json["resposta"] = null;
            $json["respondidoEm"] = null;
        }
        return $json;
    }

}
