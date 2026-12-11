<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Criptografia;

use const URL_SITE;

/**
 * Inscrição na newsletter (E55): e-mail, consentimento (data e IP) e situação. Nasce pendente e só vira confirmada com o clique
 * no link do e-mail. O token do link é seletor + validador, como o da tabela token: o banco guarda só o hash do validador, que
 * é trocado a cada e-mail enviado e depois de confirmar.
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class ModelInscricao implements JsonSerializable {

    const ORIGEM_RODAPE = 1;
    const ORIGEM_CONTA = 2;
    const ORIGEM_CHECKOUT = 3;
    const SITUACAO_PENDENTE = 1;
    const SITUACAO_CONFIRMADA = 2;
    const SITUACAO_DESCADASTRADA = 3;
    const DIAS_CONFIRMACAO = 7;
    const MINUTOS_REENVIO = 5;
    const ROTA_CONFIRMAR = "/newsletter/confirmar?token=";
    const ROTA_DESCADASTRAR = "/newsletter/descadastrar?token=";

    private $id;
    private $email;
    private $idUsuario;
    private $origem = self::ORIGEM_RODAPE;
    private $situacao = self::SITUACAO_PENDENTE;
    private $consentidoEm;
    private $ip;
    private $seletor;
    private $validador;
    private $descadastro;
    private $confirmadoEm;
    private $descadastradoEm;
    private $criadoEm;
    private $atualizadoEm;
    private $cliente;
    private $conta = false;
    private $painel = false;

    /** Retorna o id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Retorna o e-mail. */
    public function getEmail() {
        return $this->email;
    }

    /** Define o e-mail. */
    public function setEmail($email) {
        $this->email = $email;
        return $this;
    }

    /** Retorna o id do usuário. */
    public function getIdUsuario() {
        return $this->idUsuario;
    }

    /** Define o id do usuário. */
    public function setIdUsuario($idUsuario) {
        $this->idUsuario = $idUsuario;
        return $this;
    }

    /** Retorna de onde veio a inscrição. */
    public function getOrigem() {
        return $this->origem;
    }

    /** Define de onde veio a inscrição. */
    public function setOrigem($origem) {
        $this->origem = $origem;
        return $this;
    }

    /** Retorna a situação. */
    public function getSituacao() {
        return $this->situacao;
    }

    /** Define a situação. */
    public function setSituacao($situacao) {
        $this->situacao = $situacao;
        return $this;
    }

    /** Retorna a data e hora do consentimento. */
    public function getConsentidoEm() {
        return $this->consentidoEm;
    }

    /** Define a data e hora do consentimento. */
    public function setConsentidoEm($consentidoEm) {
        $this->consentidoEm = $consentidoEm;
        return $this;
    }

    /** Retorna o IP de origem. */
    public function getIp() {
        return $this->ip;
    }

    /** Define o IP de origem. */
    public function setIp($ip) {
        $this->ip = $ip;
        return $this;
    }

    /** Retorna o seletor público do token de descadastro. */
    public function getSeletor() {
        return $this->seletor;
    }

    /** Define o seletor público do token de descadastro. */
    public function setSeletor($seletor) {
        $this->seletor = $seletor;
        return $this;
    }

    /** Retorna o validador do token de descadastro. */
    public function getValidador() {
        return $this->validador;
    }

    /** Define o validador do token de descadastro. */
    public function setValidador($validador) {
        $this->validador = $validador;
        return $this;
    }

    /** Retorna o token de descadastro. */
    public function getDescadastro() {
        return $this->descadastro;
    }

    /** Define o token de descadastro. */
    public function setDescadastro($descadastro) {
        $this->descadastro = $descadastro;
        return $this;
    }

    /** Retorna a data e hora da confirmação do e-mail. */
    public function getConfirmadoEm() {
        return $this->confirmadoEm;
    }

    /** Define a data e hora da confirmação do e-mail. */
    public function setConfirmadoEm($confirmadoEm) {
        $this->confirmadoEm = $confirmadoEm;
        return $this;
    }

    /** Retorna a data e hora do descadastro. */
    public function getDescadastradoEm() {
        return $this->descadastradoEm;
    }

    /** Define a data e hora do descadastro. */
    public function setDescadastradoEm($descadastradoEm) {
        $this->descadastradoEm = $descadastradoEm;
        return $this;
    }

    /** Retorna a data e hora de criação (AAAA-MM-DD HH:MM:SS). */
    public function getCriadoEm() {
        return $this->criadoEm;
    }

    /** Define a data e hora de criação (AAAA-MM-DD HH:MM:SS). */
    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /** Retorna a data e hora da última alteração (AAAA-MM-DD HH:MM:SS). */
    public function getAtualizadoEm() {
        return $this->atualizadoEm;
    }

    /** Define a data e hora da última alteração (AAAA-MM-DD HH:MM:SS). */
    public function setAtualizadoEm($atualizadoEm) {
        $this->atualizadoEm = $atualizadoEm;
        return $this;
    }

    /** Retorna o cliente dono da inscrição. */
    public function getCliente() {
        return $this->cliente;
    }

    /** Define o cliente dono da inscrição. */
    public function setCliente($cliente) {
        $this->cliente = $cliente;
        return $this;
    }

    /**
     * Liga o formato do painel (Dono): sem token nem IP.
     */
    public function setPainel($painel) {
        $this->painel = $painel;
        return $this;
    }

    /**
     * Recorte da auditoria do descadastro pelo painel: só a situação (nunca o e-mail inteiro).
     */
    public function getRecorteAuditoria() {
        return ["situacao" => $this->getSituacaoTexto()];
    }

    /**
     * Recorte da auditoria da exportação: filtros usados (busca só como "Informada") e o total de linhas.
     */
    public static function getRecorteExportacao($situacao, $busca, $linhas) {
        $recorte = [];
        if ($situacao !== null) {
            $modelo = new ModelInscricao();
            $modelo->setSituacao($situacao);
            $recorte["situacao"] = $modelo->getSituacaoTexto();
        }
        if ($busca !== null) {
            $recorte["busca"] = "Informada";
        }
        $recorte["linhas"] = (int) $linhas;
        return $recorte;
    }

    /**
     * Liga o formato da área da conta (situacao nao / pendente / inscrito e desde), que nunca leva o token.
     */
    public function setConta($conta) {
        $this->conta = $conta;
        return $this;
    }

    /** Texto curto da situação da inscrição (confirmada, descadastrada ou pendente). */
    public function getSituacaoTexto() {
        if ($this->isConfirmada()) {
            return "confirmada";
        }
        if ($this->isDescadastrada()) {
            return "descadastrada";
        }
        return "pendente";
    }

    /** Texto curto da origem da inscrição, usado na exportação. */
    public function getOrigemTexto() {
        if ((int) $this->origem === self::ORIGEM_CONTA) {
            return "conta";
        }
        if ((int) $this->origem === self::ORIGEM_CHECKOUT) {
            return "checkout";
        }
        return "rodape";
    }

    /**
     * Texto da situação para o painel e o CSV.
     */
    public function getSituacaoDescricao() {
        if ($this->isConfirmada()) {
            return "Confirmada";
        }
        if ($this->isDescadastrada()) {
            return "Descadastrada";
        }
        return "Pendente";
    }

    /** Texto da origem da inscrição para exibição. */
    public function getOrigemDescricao() {
        if ((int) $this->origem === self::ORIGEM_CONTA) {
            return "Conta do cliente";
        }
        if ((int) $this->origem === self::ORIGEM_CHECKOUT) {
            return "Checkout";
        }
        return "Rodapé";
    }

    /** Indica se a inscrição aguarda a confirmação do e-mail. */
    public function isPendente() {
        return (int) $this->situacao === self::SITUACAO_PENDENTE;
    }

    /** Indica se a inscrição foi confirmada pelo link do e-mail. */
    public function isConfirmada() {
        return (int) $this->situacao === self::SITUACAO_CONFIRMADA;
    }

    /** Indica se o cliente cancelou a inscrição. */
    public function isDescadastrada() {
        return (int) $this->situacao === self::SITUACAO_DESCADASTRADA;
    }

    /**
     * Token estável do descadastro (64 hexadecimais), gerado na confirmação. Fica em texto no banco de propósito: só permite
     * descadastrar e precisa ir em todo e-mail enviado, sem trocar a cada uso.
     */
    public static function gerarDescadastro() {
        return bin2hex(random_bytes(32));
    }

    /** Confere o formato do token de descadastro (64 hexadecimais). */
    public static function isDescadastroValido($token) {
        return is_string($token) && preg_match("/^[a-f0-9]{64}$/", $token) === 1;
    }

    /**
     * Link de descadastro para o rodapé dos e-mails (boas-vindas e campanhas); null enquanto a inscrição não foi confirmada.
     */
    public function getLinkDescadastro() {
        if ($this->descadastro === null || $this->descadastro === "") {
            return null;
        }
        return URL_SITE . self::ROTA_DESCADASTRAR . $this->descadastro;
    }

    /** Confere se a origem é uma das aceitas na inscrição pelo cliente (rodapé ou conta). */
    public static function isOrigemValida($origem) {
        return $origem === self::ORIGEM_RODAPE || $origem === self::ORIGEM_CONTA;
    }

    /**
     * Gera seletor e validador aleatórios, guarda só o hash do validador e devolve o token (seletor + validador).
     */
    public function gerarTokenPublico() {
        $seletor = Criptografia::gerarToken(ModelToken::BYTES_SELETOR);
        $this->seletor = $seletor;
        return $seletor . $this->renovarValidador();
    }

    /**
     * Troca o validador por outro aleatório (o hash vai para $this->validador) e devolve o token completo para o link do e-mail.
     */
    public function renovarToken() {
        return $this->seletor . $this->renovarValidador();
    }

    /** Gera um novo validador, guarda só o hash e devolve o valor em texto para o link. */
    private function renovarValidador() {
        $validador = Criptografia::gerarToken(ModelToken::BYTES_VALIDADOR);
        $this->validador = Criptografia::hashToken($validador);
        return $validador;
    }

    /**
     * Confere, em tempo constante, se o token recebido tem o validador desta inscrição.
     */
    public function isTokenPublicoValido($tokenPublico) {
        $validador = substr((string) $tokenPublico, ModelToken::BYTES_SELETOR * 2);
        return Criptografia::compararToken($this->validador, Criptografia::hashToken($validador));
    }

    /** Formato na API: resumo da conta do cliente, versão do painel ou versão pública. */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        if ($this->conta) {
            $situacao = "nao";
            $desde = null;
            if ($this->isConfirmada()) {
                $situacao = "inscrito";
                $desde = $this->confirmadoEm;
            } elseif ($this->isPendente()) {
                $situacao = "pendente";
            }
            return [
                "situacao" => $situacao,
                "desde" => $desde
            ];
        }
        if ($this->painel) {
            return [
                "id" => (int) $this->id,
                "email" => $this->email,
                "situacao" => (int) $this->situacao,
                "situacaoDescricao" => $this->getSituacaoDescricao(),
                "origem" => (int) $this->origem,
                "origemDescricao" => $this->getOrigemDescricao(),
                "cliente" => $this->cliente,
                "consentidoEm" => $this->consentidoEm,
                "confirmadoEm" => $this->confirmadoEm,
                "descadastradoEm" => $this->descadastradoEm,
                "criadoEm" => $this->criadoEm
            ];
        }
        return [
            "id" => (int) $this->id,
            "origem" => (int) $this->origem,
            "situacao" => (int) $this->situacao,
            "criadoEm" => $this->criadoEm
        ];
    }

}
