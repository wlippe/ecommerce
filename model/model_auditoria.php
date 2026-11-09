<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Json;

/**
 * Registro de auditoria do painel: quem (usuário ou Sistema) fez que ação em qual registro, de que IP, com o antes e o depois.
 * Só se insere (imutável) e na mesma transação da mudança. Antes e depois são o JSON de um "recorte" do registro: um mapa
 * campo => valor que cada model devolve em getRecorteAuditoria(), só com o que importa e já mascarado. O mapa existe só
 * para virar este JSON e nunca circula fora da auditoria. autor é o nome lido do usuário (relacionamento: não é coluna).
 * @author Walter Felipe Bachmann
 * @since 09/11/2026
 */
class ModelAuditoria implements JsonSerializable {

    const PRODUTO_PRECO = "produto.preco";
    const PRODUTO_STATUS = "produto.status";
    const USUARIO_CADASTRO = "usuario.cadastro";
    const USUARIO_NOME = "usuario.nome";
    const USUARIO_SENHA = "usuario.senha";
    const USUARIO_2FA_ATIVAR = "usuario.2fa_ativar";
    const USUARIO_2FA_DESATIVAR = "usuario.2fa_desativar";
    const USUARIO_2FA_CODIGOS = "usuario.2fa_codigos";
    const CONTA_SALVAR = "conta.salvar";
    const CONTA_REMOVER = "conta.remover";
    const RECEBIMENTO_SALVAR = "recebimento.salvar";
    const RECEBIMENTO_REMOVER = "recebimento.remover";
    const TRANSPORTADORA_SALVAR = "transportadora.salvar";
    const TRANSPORTADORA_REMOVER = "transportadora.remover";
    const PEDIDO_CONFIRMAR = "pedido.confirmar";
    const PEDIDO_CANCELAR = "pedido.cancelar";
    const PEDIDO_ESTORNAR = "pedido.estornar";
    const PEDIDO_EXPORTAR = "pedido.exportar";
    const DEVOLUCAO_AVALIAR = "devolucao.avaliar";
    const ACOES = [
        self::PRODUTO_PRECO => "Preço do produto alterado",
        self::PRODUTO_STATUS => "Situação do produto alterada",
        self::USUARIO_CADASTRO => "Usuário cadastrado",
        self::USUARIO_NOME => "Nome do usuário alterado",
        self::USUARIO_SENHA => "Senha do usuário alterada",
        self::USUARIO_2FA_ATIVAR => "Duas etapas ativadas",
        self::USUARIO_2FA_DESATIVAR => "Duas etapas desativadas",
        self::USUARIO_2FA_CODIGOS => "Códigos de recuperação gerados",
        self::CONTA_SALVAR => "Conta bancária salva",
        self::CONTA_REMOVER => "Conta bancária excluída",
        self::RECEBIMENTO_SALVAR => "Meio de pagamento salvo",
        self::RECEBIMENTO_REMOVER => "Meio de pagamento excluído",
        self::TRANSPORTADORA_SALVAR => "Transportadora salva",
        self::TRANSPORTADORA_REMOVER => "Transportadora excluída",
        self::PEDIDO_CONFIRMAR => "Pagamento do pedido confirmado",
        self::PEDIDO_CANCELAR => "Pedido cancelado",
        self::PEDIDO_ESTORNAR => "Estorno do pedido feito",
        self::PEDIDO_EXPORTAR => "Pedidos exportados em CSV",
        self::DEVOLUCAO_AVALIAR => "Devolução avaliada"
    ];
    const ENTIDADE_PRODUTO = "produto";
    const ENTIDADE_USUARIO = "usuario";
    const ENTIDADE_CONTA = "conta";
    const ENTIDADE_RECEBIMENTO = "recebimento";
    const ENTIDADE_TRANSPORTADORA = "transportadora";
    const ENTIDADE_PEDIDO = "pedido";
    const ENTIDADE_DEVOLUCAO = "devolucao";
    const AUTOR_SISTEMA = "Sistema";
    const TAMANHO_IP = 45;
    // Quantos caracteres finais de uma chave PIX ou documento aparecem no registro.
    const CARACTERES_VISIVEIS = 4;

    private $id;
    private $idUsuario;
    private $acao;
    private $entidade;
    private $idEntidade;
    private $antes;
    private $depois;
    private $ip;
    private $criadoEm;
    private $autor;

    // Não é coluna: a lista não leva antes e depois (só o detalhe).
    private $resumido = false;

    public function getId() {
        return $this->id;
    }

    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    public function getIdUsuario() {
        return $this->idUsuario;
    }

    public function setIdUsuario($idUsuario) {
        $this->idUsuario = $idUsuario;
        return $this;
    }

    public function getAcao() {
        return $this->acao;
    }

    public function setAcao($acao) {
        $this->acao = $acao;
        return $this;
    }

    public function getEntidade() {
        return $this->entidade;
    }

    public function setEntidade($entidade) {
        $this->entidade = $entidade;
        return $this;
    }

    public function getIdEntidade() {
        return $this->idEntidade;
    }

    public function setIdEntidade($idEntidade) {
        $this->idEntidade = $idEntidade;
        return $this;
    }

    public function getAntes() {
        return $this->antes;
    }

    public function setAntes($antes) {
        $this->antes = $antes;
        return $this;
    }

    public function getDepois() {
        return $this->depois;
    }

    public function setDepois($depois) {
        $this->depois = $depois;
        return $this;
    }

    public function getIp() {
        return $this->ip;
    }

    public function setIp($ip) {
        $this->ip = $ip;
        return $this;
    }

    public function getCriadoEm() {
        return $this->criadoEm;
    }

    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    public function getAutor() {
        return $this->autor;
    }

    public function setAutor($autor) {
        $this->autor = $autor;
        return $this;
    }

    public function isResumido() {
        return $this->resumido;
    }

    public function setResumido($resumido) {
        $this->resumido = $resumido;
        return $this;
    }

    public static function isAcaoValida($acao) {
        return is_string($acao) && isset(self::ACOES[$acao]);
    }

    public function getAcaoTexto() {
        if (isset(self::ACOES[(string) $this->acao])) {
            return self::ACOES[$this->acao];
        }
        return $this->acao;
    }

    /**
     * Sem usuário, a ação foi do sistema; usuário sem nome lido também aparece como "Sistema".
     */
    public function getAutorNome() {
        if ($this->idUsuario === null || $this->autor === null || $this->autor === "") {
            return self::AUTOR_SISTEMA;
        }
        return $this->autor;
    }

    /**
     * Grava o recorte (mapa campo => valor) como JSON em "antes"; recorte vazio ou null grava null.
     */
    public function setRecorteAntes($recorte) {
        $this->antes = self::codificar($recorte);
        return $this;
    }

    public function setRecorteDepois($recorte) {
        $this->depois = self::codificar($recorte);
        return $this;
    }

    /**
     * Do recorte, só os campos cujo valor é diferente no outro (ou que o outro não tem): o que de fato mudou.
     */
    public static function getAlterados($recorte, $outro) {
        $alterados = [];
        if (!is_array($recorte)) {
            return $alterados;
        }
        foreach ($recorte as $campo => $valor) {
            if (!is_array($outro) || !array_key_exists($campo, $outro) || $outro[$campo] !== $valor) {
                $alterados[$campo] = $valor;
            }
        }
        return $alterados;
    }

    /**
     * Esconde o começo de uma chave PIX ou documento: só os últimos caracteres aparecem ("***0181"). Vazio vira null.
     */
    public static function mascarar($valor) {
        $texto = trim((string) $valor);
        if ($texto === "") {
            return null;
        }
        if (mb_strlen($texto) <= self::CARACTERES_VISIVEIS) {
            return "***";
        }
        return "***" . mb_substr($texto, -self::CARACTERES_VISIVEIS);
    }

    private static function codificar($recorte) {
        if (!is_array($recorte) || empty($recorte)) {
            return null;
        }
        return Json::encode($recorte);
    }

    /**
     * Formato da API: a lista leva só os dados do registro; o detalhe leva também antes e depois (objetos campo => valor).
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $idEntidade = null;
        if ($this->idEntidade !== null) {
            $idEntidade = (int) $this->idEntidade;
        }
        $json = [
            "id" => (int) $this->id,
            "acao" => $this->acao,
            "acaoTexto" => $this->getAcaoTexto(),
            "entidade" => $this->entidade,
            "idEntidade" => $idEntidade,
            "autor" => $this->getAutorNome(),
            "ip" => $this->ip,
            "criadoEm" => $this->criadoEm
        ];
        if (!$this->resumido) {
            $json["antes"] = Json::decode($this->antes);
            $json["depois"] = Json::decode($this->depois);
        }
        return $json;
    }

}
