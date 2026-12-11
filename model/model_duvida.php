<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Dúvida de um cliente sobre um produto (E58): pergunta em texto puro, resposta da loja e a moderação (pendente, publicada ou
 * recusada). Só a publicada, com resposta, é pública. produto, nome, email e excluido vêm do JOIN das consultas (não são colunas
 * da duvida). O JSON tem três visões: a do cliente (padrão), a pública e a do painel.
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class ModelDuvida implements JsonSerializable {

    const SITUACAO_PENDENTE = 1;
    const SITUACAO_PUBLICADA = 2;
    const SITUACAO_RECUSADA = 3;
    const SITUACOES = [
        self::SITUACAO_PENDENTE => "Aguardando resposta",
        self::SITUACAO_PUBLICADA => "Publicada",
        self::SITUACAO_RECUSADA => "Não publicada"
    ];
    const TAMANHO_MINIMO_PERGUNTA = 5;
    const TAMANHO_PERGUNTA = 500;
    const TAMANHO_RESPOSTA = 1000;
    const LIMITE_PENDENTES = 5;
    const POR_PAGINA_PUBLICA = 5;
    const AUTOR_ANONIMO = "Cliente";
    const VISAO_CLIENTE = 1;
    const VISAO_PUBLICA = 2;
    const VISAO_PAINEL = 3;

    private $id;
    private $idProduto;
    private $idUsuario;
    private $pergunta;
    private $resposta;
    private $idRespondente;
    private $situacao = self::SITUACAO_PENDENTE;
    private $respondidoEm;
    private $criadoEm;
    private $atualizadoEm;
    private $produto;
    private $nome;
    private $email;
    private $excluido;
    private $respondente;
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

    /** Pergunta. */
    public function getPergunta() {
        return $this->pergunta;
    }

    /** Define a pergunta. */
    public function setPergunta($pergunta) {
        $this->pergunta = $pergunta;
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

    /** Id do administrador que respondeu. */
    public function getIdRespondente() {
        return $this->idRespondente;
    }

    /** Define o id de quem respondeu. */
    public function setIdRespondente($idRespondente) {
        $this->idRespondente = $idRespondente;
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

    /** Data e hora da resposta. */
    public function getRespondidoEm() {
        return $this->respondidoEm;
    }

    /** Define a data da resposta. */
    public function setRespondidoEm($respondidoEm) {
        $this->respondidoEm = $respondidoEm;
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

    /** Quem respondeu. */
    public function getRespondente() {
        return $this->respondente;
    }

    /** Define quem respondeu. */
    public function setRespondente($respondente) {
        $this->respondente = $respondente;
        return $this;
    }

    /** Define a visão de saída (VISAO_*). */
    public function setVisao($visao) {
        $this->visao = $visao;
        return $this;
    }

    /** Dúvida aguardando moderação. */
    public function isPendente() {
        return (int) $this->situacao === self::SITUACAO_PENDENTE;
    }

    /** Dúvida publicada na loja. */
    public function isPublicada() {
        return (int) $this->situacao === self::SITUACAO_PUBLICADA;
    }

    /** Dúvida recusada. */
    public function isRecusada() {
        return (int) $this->situacao === self::SITUACAO_RECUSADA;
    }

    /** Texto da situação; vazio se desconhecida. */
    public function getSituacaoDescricao() {
        if (isset(self::SITUACOES[(int) $this->situacao])) {
            return self::SITUACOES[(int) $this->situacao];
        }
        return "";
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
     * Caminho da página do produto da dúvida (/produto/<slug>-<id>), montado com o nome lido pelo JOIN.
     */
    public function getCaminhoProduto() {
        $produto = new ModelProduto();
        $produto->setId($this->idProduto);
        $produto->setNome($this->produto);
        return $produto->getCaminho();
    }

    /**
     * Recorte da situação para a auditoria (duvida.recusar): só a situação por extenso, nunca pergunta nem resposta.
     */
    public function getRecorteSituacaoAuditoria() {
        return ["situacao" => $this->getSituacaoDescricao()];
    }

    /**
     * Recorte da resposta para a auditoria (duvida.responder): a situação e "resposta: alterada", nunca o texto.
     */
    public function getRecorteRespostaAuditoria() {
        return ["situacao" => $this->getSituacaoDescricao(), "resposta" => "alterada"];
    }

    /**
     * Formato da API conforme a visão: pública (só publicadas, sem e-mail nem id do usuário), cliente (o autor) ou painel
     * (tudo, com produto e cliente).
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        if ($this->visao === self::VISAO_PUBLICA) {
            return [
                "id" => (int) $this->id,
                "autor" => $this->getAutor(),
                "pergunta" => $this->pergunta,
                "resposta" => $this->resposta,
                "respondidoEm" => $this->respondidoEm,
                "criadoEm" => $this->criadoEm
            ];
        }
        $json = [
            "id" => (int) $this->id,
            "idProduto" => (int) $this->idProduto,
            "pergunta" => $this->pergunta,
            "situacao" => (int) $this->situacao,
            "situacaoDescricao" => $this->getSituacaoDescricao(),
            "resposta" => $this->resposta,
            "respondidoEm" => $this->respondidoEm,
            "criadoEm" => $this->criadoEm
        ];
        if ($this->visao === self::VISAO_PAINEL) {
            $json["produto"] = $this->produto;
            $json["caminho"] = $this->getCaminhoProduto();
            $json["respondente"] = $this->respondente;
            $json["cliente"] = $this->nome;
            $json["email"] = $this->email;
            $json["atualizadoEm"] = $this->atualizadoEm;
            return $json;
        }
        if (!$this->isPublicada()) {
            $json["resposta"] = null;
            $json["respondidoEm"] = null;
        }
        return $json;
    }

}
