<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Dinheiro;

/**
 * Usuário da aplicação (administrador ou cliente); a senha guardada é sempre o hash.
 * @author Walter Felipe Bachmann
 * @since 19/07/2023
 */
class ModelUsuario implements JsonSerializable {

    const TIPO_ADMIN = 0;
    const TIPO_CLIENTE = 1;
    const PAPEL_DONO = 1;
    const PAPEL_OPERADOR = 2;
    const PAPEIS = [self::PAPEL_DONO => "Dono", self::PAPEL_OPERADOR => "Operador"];
    // Áreas do painel (o id é o da seção do menu e o argumento do ->permissao() das rotas).
    const AREA_DASHBOARD = "dashboard";
    const AREA_PEDIDOS = "pedidos";
    const AREA_EMAILS = "emails";
    const AREA_CLIENTES = "clientes";
    const AREA_PRODUTOS = "produtos";
    const AREA_ESTOQUE = "estoque";
    const AREA_ATRIBUTOS = "atributos";
    const AREA_CONTA = "conta";
    const AREA_PAGAMENTOS = "pagamentos";
    const AREA_USUARIOS = "usuarios";
    const AREA_AUDITORIA = "auditoria";
    const AREA_INCIDENTES = "incidentes";
    const AREA_VISUAL = "visual";
    const AREA_TRANSPORTADORAS = "transportadoras";
    const AREA_PAGINAS = "paginas";
    const AREA_RELATORIOS = "relatorios";
    const AREA_CUPONS = "cupons";
    const AREA_PROMOCOES = "promocoes";
    const AREA_AVALIACOES = "avaliacoes";
    const AREA_NEWSLETTER = "newsletter";
    const AREA_CAMPANHAS = "campanhas";
    const AREA_ATENDIMENTO = "atendimento";
    const AREA_FUNCIONALIDADES = "funcionalidades";
    // Operador: o dia a dia da loja. O Dono tem todas, inclusive as que só ele acessa (pagamentos, usuários, auditoria, incidentes, personalizar site, transportadoras, páginas, relatórios, cupons, promoções e newsletter). A moderação das avaliações (E54) é rotina: as duas têm.
    const AREAS_OPERADOR = [
        self::AREA_DASHBOARD, self::AREA_PEDIDOS, self::AREA_EMAILS, self::AREA_CLIENTES,
        self::AREA_PRODUTOS, self::AREA_ESTOQUE, self::AREA_ATRIBUTOS, self::AREA_CONTA, self::AREA_AVALIACOES, self::AREA_ATENDIMENTO
    ];
    const AREAS_DONO = [
        self::AREA_DASHBOARD, self::AREA_PEDIDOS, self::AREA_EMAILS, self::AREA_CLIENTES,
        self::AREA_PRODUTOS, self::AREA_ESTOQUE, self::AREA_ATRIBUTOS, self::AREA_CONTA,
        self::AREA_PAGAMENTOS, self::AREA_USUARIOS, self::AREA_AUDITORIA, self::AREA_INCIDENTES,
        self::AREA_VISUAL, self::AREA_TRANSPORTADORAS, self::AREA_PAGINAS, self::AREA_RELATORIOS, self::AREA_CUPONS, self::AREA_PROMOCOES, self::AREA_AVALIACOES, self::AREA_NEWSLETTER, self::AREA_CAMPANHAS, self::AREA_ATENDIMENTO,
        self::AREA_FUNCIONALIDADES
    ];
    const NOME_EXCLUIDO = "Cliente excluído";
    const DOMINIO_EXCLUIDO = "anonimo.invalid";
    const CONFIRMACAO_EXCLUSAO = "EXCLUIR";

    private $id;
    private $nome;
    private $email;
    private $telefone;
    private $emailNovo;
    private $senha;
    private $tipo = self::TIPO_CLIENTE;
    private $papel;
    private $ativo = 1;
    private $verificadoEm;
    private $totpSegredo;
    private $totpAtivoEm;
    private $totpPasso;
    private $criadoEm;
    private $excluidoEm;
    // Só no painel de clientes (lidos junto na consulta; não são colunas da tabela): agregados dos pedidos, endereços e a lista de pedidos.
    private $quantidadePedidos;
    private $totalPago;
    private $ultimoPedidoEm;
    private $quantidadeEnderecos;
    private $pedidos;
    private $painel = false;
    // Só no usuário atual do painel (não é coluna): as funcionalidades efetivas (F03); null não sai no JSON.
    private $funcionalidades = null;

    /** Id do usuário. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do usuário. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Nome do usuário. */
    public function getNome() {
        return $this->nome;
    }

    /** Define o nome do usuário. */
    public function setNome($nome) {
        $this->nome = $nome;
        return $this;
    }

    /** E-mail de login do usuário. */
    public function getEmail() {
        return $this->email;
    }

    /** Define o e-mail de login do usuário. */
    public function setEmail($email) {
        $this->email = $email;
        return $this;
    }

    /** Telefone do cliente (DDD e número, só dígitos; null se não informado). */
    public function getTelefone() {
        return $this->telefone;
    }

    /** Define o telefone do cliente (DDD e número, só dígitos; null se não informado). */
    public function setTelefone($telefone) {
        $this->telefone = $telefone;
        return $this;
    }

    /** E-mail pedido na troca, aguardando a confirmação pelo link. */
    public function getEmailNovo() {
        return $this->emailNovo;
    }

    /** Define o e-mail pedido na troca, aguardando a confirmação pelo link. */
    public function setEmailNovo($emailNovo) {
        $this->emailNovo = $emailNovo;
        return $this;
    }

    /** Hash da senha (nunca a senha em texto). */
    public function getSenha() {
        return $this->senha;
    }

    /** Define o hash da senha (nunca a senha em texto). */
    public function setSenha($senha) {
        $this->senha = $senha;
        return $this;
    }

    /** Tipo do usuário (TIPO_ADMIN ou TIPO_CLIENTE). */
    public function getTipo() {
        return $this->tipo;
    }

    /** Define o tipo do usuário (TIPO_ADMIN ou TIPO_CLIENTE). */
    public function setTipo($tipo) {
        $this->tipo = $tipo;
        return $this;
    }

    /** Papel do administrador (PAPEL_*; null no cliente). */
    public function getPapel() {
        return $this->papel;
    }

    /** Define o papel do administrador (PAPEL_*; null no cliente). */
    public function setPapel($papel) {
        $this->papel = $papel;
        return $this;
    }

    /** Indica se a conta está ativa (1) ou desativada (0). */
    public function getAtivo() {
        return $this->ativo;
    }

    /** Define se a conta está ativa (1) ou desativada (0). */
    public function setAtivo($ativo) {
        $this->ativo = $ativo;
        return $this;
    }

    /** Data e hora da confirmação do e-mail (null: não confirmado). */
    public function getVerificadoEm() {
        return $this->verificadoEm;
    }

    /** Define a data e hora da confirmação do e-mail (null: não confirmado). */
    public function setVerificadoEm($verificadoEm) {
        $this->verificadoEm = $verificadoEm;
        return $this;
    }

    /** Segredo das duas etapas, cifrado (null: desativadas). */
    public function getTotpSegredo() {
        return $this->totpSegredo;
    }

    /** Define o segredo das duas etapas, cifrado (null: desativadas). */
    public function setTotpSegredo($totpSegredo) {
        $this->totpSegredo = $totpSegredo;
        return $this;
    }

    /** Data e hora da ativação das duas etapas (null: desativadas). */
    public function getTotpAtivoEm() {
        return $this->totpAtivoEm;
    }

    /** Define a data e hora da ativação das duas etapas (null: desativadas). */
    public function setTotpAtivoEm($totpAtivoEm) {
        $this->totpAtivoEm = $totpAtivoEm;
        return $this;
    }

    /** Último passo de 30 s do código aceito (impede reutilizar o código). */
    public function getTotpPasso() {
        return $this->totpPasso;
    }

    /** Define o último passo de 30 s do código aceito (impede reutilizar o código). */
    public function setTotpPasso($totpPasso) {
        $this->totpPasso = $totpPasso;
        return $this;
    }

    /** Data e hora da exclusão (anonimização) da conta pelo titular. */
    public function getExcluidoEm() {
        return $this->excluidoEm;
    }

    /** Define a data e hora da exclusão (anonimização) da conta pelo titular. */
    public function setExcluidoEm($excluidoEm) {
        $this->excluidoEm = $excluidoEm;
        return $this;
    }

    /** Data e hora de criação do registro. */
    public function getCriadoEm() {
        return $this->criadoEm;
    }

    /** Define a data e hora de criação do registro. */
    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /** Quantidade de pedidos do cliente (só no painel de clientes). */
    public function getQuantidadePedidos() {
        return $this->quantidadePedidos;
    }

    /** Define a quantidade de pedidos do cliente (só no painel de clientes). */
    public function setQuantidadePedidos($quantidadePedidos) {
        $this->quantidadePedidos = $quantidadePedidos;
        return $this;
    }

    /** Total pago pelo cliente, em reais (só no painel de clientes). */
    public function getTotalPago() {
        return $this->totalPago;
    }

    /** Define o total pago pelo cliente, em reais (só no painel de clientes). */
    public function setTotalPago($totalPago) {
        $this->totalPago = $totalPago;
        return $this;
    }

    /** Data e hora do último pedido do cliente (só no painel de clientes). */
    public function getUltimoPedidoEm() {
        return $this->ultimoPedidoEm;
    }

    /** Define a data e hora do último pedido do cliente (só no painel de clientes). */
    public function setUltimoPedidoEm($ultimoPedidoEm) {
        $this->ultimoPedidoEm = $ultimoPedidoEm;
        return $this;
    }

    /** Quantidade de endereços salvos do cliente (só no detalhe do painel). */
    public function getQuantidadeEnderecos() {
        return $this->quantidadeEnderecos;
    }

    /** Define a quantidade de endereços salvos do cliente (só no detalhe do painel). */
    public function setQuantidadeEnderecos($quantidadeEnderecos) {
        $this->quantidadeEnderecos = $quantidadeEnderecos;
        return $this;
    }

    /** Pedidos resumidos do cliente (só no detalhe do painel). */
    public function getPedidos() {
        return $this->pedidos;
    }

    /** Define os pedidos resumidos do cliente (só no detalhe do painel). */
    public function setPedidos($pedidos) {
        $this->pedidos = $pedidos;
        return $this;
    }

    /** Indica se o JSON sai no formato do painel de clientes. */
    public function isPainel() {
        return $this->painel;
    }

    /** Define se o JSON sai no formato do painel de clientes. */
    public function setPainel($painel) {
        $this->painel = $painel;
        return $this;
    }

    /**
     * Só um tipo numérico igual a TIPO_ADMIN conta: null ou texto não viram 0 (admin) por engano.
     */
    public function isAdmin() {
        return is_numeric($this->tipo) && (int) $this->tipo === self::TIPO_ADMIN;
    }

    /**
     * Assinatura guardada na sessão: muda quando a senha ou o e-mail mudam ou a verificação em duas etapas é ativada ou
     * desativada, derrubando as sessões abertas antes.
     */
    public function getAssinaturaSessao() {
        $base = (string) $this->senha . "|" . mb_strtolower((string) $this->email);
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
     * Só o administrador com papel Dono (numérico, igual a PAPEL_DONO) é Dono.
     */
    public function isDono() {
        return $this->isAdmin() && is_numeric($this->papel) && (int) $this->papel === self::PAPEL_DONO;
    }

    /**
     * Só o ativo = 1 entra; o desativado perde o acesso (as sessões abertas caem na próxima requisição).
     */
    public function isAtivo() {
        return is_numeric($this->ativo) && (int) $this->ativo === 1;
    }

    /** Confere se o papel é uma das constantes PAPEL_*. */
    public static function isPapelValido($papel) {
        return is_int($papel) && isset(self::PAPEIS[$papel]);
    }

    /** Funcionalidades efetivas do painel (null não sai no JSON). */
    public function getFuncionalidades() {
        return $this->funcionalidades;
    }

    /** Define as funcionalidades efetivas do painel (null não sai no JSON). */
    public function setFuncionalidades($funcionalidades) {
        $this->funcionalidades = $funcionalidades;
        return $this;
    }

    /**
     * Áreas do painel que o papel acessa (lista vazia para cliente ou administrador sem papel).
     */
    public function getAreas() {
        if (!$this->isAdmin() || !is_numeric($this->papel)) {
            return [];
        }
        if ((int) $this->papel === self::PAPEL_DONO) {
            return self::AREAS_DONO;
        }
        if ((int) $this->papel === self::PAPEL_OPERADOR) {
            return self::AREAS_OPERADOR;
        }
        return [];
    }

    /** O papel do usuário acessa a área do painel. */
    public function temPermissao($area) {
        return in_array($area, $this->getAreas(), true);
    }

    /** Papel como inteiro para o JSON (null sem papel). */
    private function getPapelNumero() {
        if ($this->papel === null) {
            return null;
        }
        return (int) $this->papel;
    }

    /** Texto do papel do administrador (vazio no cliente). */
    public function getPapelDescricao() {
        if ($this->isAdmin() && is_numeric($this->papel) && isset(self::PAPEIS[(int) $this->papel])) {
            return self::PAPEIS[(int) $this->papel];
        }
        return "";
    }

    /**
     * Como no isAdmin, só um tipo numérico igual a TIPO_CLIENTE conta.
     */
    public function isCliente() {
        return is_numeric($this->tipo) && (int) $this->tipo === self::TIPO_CLIENTE;
    }

    /**
     * Conta excluída pelo titular (anonimizada): nunca entra nem aparece nas listas.
     */
    public function isExcluido() {
        return $this->excluidoEm !== null && $this->excluidoEm !== "";
    }

    /**
     * E-mail que substitui o da conta excluída: não é de ninguém (domínio reservado) e é único por conta.
     */
    public static function getEmailExcluido($id) {
        return "excluido-" . (int) $id . "@" . self::DOMINIO_EXCLUIDO;
    }

    /**
     * Recorte da exclusão da conta para a auditoria: só registra que foi excluída, sem nome, e-mail nem outro dado pessoal.
     */
    public static function getRecorteExclusaoAuditoria() {
        return ["conta" => "excluída"];
    }

    /**
     * E-mail confirmado pelo link enviado no cadastro; o pedido da loja exige.
     */
    public function isVerificado() {
        return $this->verificadoEm !== null && $this->verificadoEm !== "";
    }

    /** Administrador ou Cliente (vazio se o tipo não for válido). */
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
     * Recorte para a auditoria (mapa campo => valor): nome, e-mail, tipo e, no administrador, o papel. Nunca a senha nem o hash.
     */
    public function getRecorteAuditoria() {
        $recorte = [
            "nome" => $this->nome,
            "email" => $this->email,
            "tipo" => $this->getTipoDescricao()
        ];
        if ($this->isAdmin()) {
            $recorte["papel"] = $this->getPapelDescricao();
        }
        return $recorte;
    }

    /**
     * Recorte da ativação ou desativação para a auditoria: só a situação.
     */
    public function getRecorteAtivoAuditoria() {
        if ($this->isAtivo()) {
            return ["ativo" => "sim"];
        }
        return ["ativo" => "não"];
    }

    /**
     * Recorte da troca de papel para a auditoria: só o papel.
     */
    public function getRecortePapelAuditoria() {
        return ["papel" => $this->getPapelDescricao()];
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
        if ($this->painel) {
            return $this->getJsonPainel();
        }
        $json = [
            "id" => (int) $this->id,
            "nome" => $this->nome,
            "email" => $this->email,
            "tipo" => (int) $this->tipo,
            "telefone" => $this->telefone,
            "emailNovo" => $this->emailNovo,
            "tipoDescricao" => $this->getTipoDescricao(),
            "papel" => $this->getPapelNumero(),
            "papelDescricao" => $this->getPapelDescricao(),
            "ativo" => $this->isAtivo(),
            "areas" => $this->getAreas(),
            "criadoEm" => $this->criadoEm,
            "verificado" => $this->isVerificado(),
            "duasEtapas" => $this->isTotpAtivo()
        ];
        if ($this->funcionalidades !== null) {
            $json["funcionalidades"] = $this->funcionalidades;
        }
        return $json;
    }

    /**
     * Formato do painel de clientes (só administrador): a conta, os agregados dos pedidos (total pago em reais) e, no detalhe, a
     * quantidade de endereços e os pedidos resumidos. Sem CPF (a conta não guarda), senha, hash nem segredo.
     */
    private function getJsonPainel() {
        $json = [
            "id" => (int) $this->id,
            "nome" => $this->nome,
            "email" => $this->email,
            "telefone" => $this->telefone,
            "verificado" => $this->isVerificado(),
            "verificadoEm" => $this->verificadoEm,
            "criadoEm" => $this->criadoEm,
            "quantidadePedidos" => (int) $this->quantidadePedidos,
            "totalPago" => Dinheiro::paraDecimal((int) Dinheiro::paraCentavos((string) $this->totalPago)),
            "ultimoPedidoEm" => $this->ultimoPedidoEm
        ];
        if ($this->quantidadeEnderecos !== null) {
            $json["quantidadeEnderecos"] = (int) $this->quantidadeEnderecos;
        }
        if ($this->pedidos !== null) {
            $json["pedidos"] = $this->pedidos;
        }
        return $json;
    }

}
