<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Usuário da aplicação (administrador ou cliente); a senha guardada é sempre o hash.
 * @author Walter Felipe Bachmann
 * @since 19/07/2023
 */
class ModelUsuario implements JsonSerializable {

    const TIPO_ADMIN = 0;
    const TIPO_CLIENTE = 1;

    private $id;
    private $nome;
    private $email;
    private $senha;
    private $tipo = self::TIPO_CLIENTE;
    private $verificadoEm;
    private $totpSegredo;
    private $totpAtivoEm;
    private $totpPasso;
    private $criadoEm;

    public function getId() {
        return $this->id;
    }

    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    public function getNome() {
        return $this->nome;
    }

    public function setNome($nome) {
        $this->nome = $nome;
        return $this;
    }

    public function getEmail() {
        return $this->email;
    }

    public function setEmail($email) {
        $this->email = $email;
        return $this;
    }

    public function getSenha() {
        return $this->senha;
    }

    public function setSenha($senha) {
        $this->senha = $senha;
        return $this;
    }

    public function getTipo() {
        return $this->tipo;
    }

    public function setTipo($tipo) {
        $this->tipo = $tipo;
        return $this;
    }

    public function getVerificadoEm() {
        return $this->verificadoEm;
    }

    public function setVerificadoEm($verificadoEm) {
        $this->verificadoEm = $verificadoEm;
        return $this;
    }

    public function getTotpSegredo() {
        return $this->totpSegredo;
    }

    public function setTotpSegredo($totpSegredo) {
        $this->totpSegredo = $totpSegredo;
        return $this;
    }

    public function getTotpAtivoEm() {
        return $this->totpAtivoEm;
    }

    public function setTotpAtivoEm($totpAtivoEm) {
        $this->totpAtivoEm = $totpAtivoEm;
        return $this;
    }

    public function getTotpPasso() {
        return $this->totpPasso;
    }

    public function setTotpPasso($totpPasso) {
        $this->totpPasso = $totpPasso;
        return $this;
    }

    public function getCriadoEm() {
        return $this->criadoEm;
    }

    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /**
     * Só um tipo numérico igual a TIPO_ADMIN conta: null ou texto não viram 0 (admin) por engano.
     */
    public function isAdmin() {
        return is_numeric($this->tipo) && (int) $this->tipo === self::TIPO_ADMIN;
    }

    /**
     * Assinatura guardada na sessão: muda quando a senha muda ou a verificação em duas etapas é ativada ou desativada,
     * derrubando as sessões abertas antes. Sem duas etapas, é a mesma de antes (só a senha).
     */
    public function getAssinaturaSessao() {
        $base = (string) $this->senha;
        if ($this->isTotpAtivo()) {
            $base .= "|" . $this->totpAtivoEm;
        }
        return hash("sha256", $base);
    }

    /**
     * Verificação em duas etapas ativa: segredo gravado e data de ativação preenchida.
     */
    public function isTotpAtivo() {
        return $this->totpAtivoEm !== null && $this->totpAtivoEm !== "" && $this->totpSegredo !== null && $this->totpSegredo !== "";
    }

    /**
     * Como no isAdmin, só um tipo numérico igual a TIPO_CLIENTE conta.
     */
    public function isCliente() {
        return is_numeric($this->tipo) && (int) $this->tipo === self::TIPO_CLIENTE;
    }

    /**
     * E-mail confirmado pelo link enviado no cadastro; o pedido da loja exige.
     */
    public function isVerificado() {
        return $this->verificadoEm !== null && $this->verificadoEm !== "";
    }

    public function getTipoDescricao() {
        if ($this->isAdmin()) {
            return "Administrador";
        }
        if ($this->isCliente()) {
            return "Cliente";
        }
        return "";
    }

    /**
     * Recorte para a auditoria (mapa campo => valor): nome, e-mail e tipo. Nunca a senha nem o hash.
     */
    public function getRecorteAuditoria() {
        return [
            "nome" => $this->nome,
            "email" => $this->email,
            "tipo" => $this->getTipoDescricao()
        ];
    }

    /**
     * Recorte da troca de senha para a auditoria: só registra que a senha mudou, nunca o valor nem o hash.
     */
    public static function getRecorteSenhaAuditoria() {
        return ["senha" => "alterada"];
    }

    /**
     * Recorte da verificação em duas etapas para a auditoria: só a situação, nunca o segredo nem códigos.
     */
    public static function getRecorteDuasEtapasAuditoria($ativa) {
        $situacao = "desativada";
        if ($ativa) {
            $situacao = "ativada";
        }
        return ["duasEtapas" => $situacao];
    }

    /**
     * Formato da API: nunca inclui a senha, o hash nem o segredo das duas etapas.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "nome" => $this->nome,
            "email" => $this->email,
            "tipo" => (int) $this->tipo,
            "tipoDescricao" => $this->getTipoDescricao(),
            "verificado" => $this->isVerificado(),
            "duasEtapas" => $this->isTotpAtivo()
        ];
    }

}
