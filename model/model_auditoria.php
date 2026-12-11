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
    const PRODUTO_CUSTO = "produto.custo";
    const USUARIO_CADASTRO = "usuario.cadastro";
    const USUARIO_NOME = "usuario.nome";
    const USUARIO_SENHA = "usuario.senha";
    const USUARIO_2FA_ATIVAR = "usuario.2fa_ativar";
    const USUARIO_2FA_DESATIVAR = "usuario.2fa_desativar";
    const USUARIO_2FA_CODIGOS = "usuario.2fa_codigos";
    const USUARIO_ATIVO = "usuario.ativo";
    const USUARIO_PAPEL = "usuario.papel";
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
    const DEVOLUCAO_ESTORNAR = "devolucao.estornar";
    const DEVOLUCAO_TROCAR = "devolucao.trocar";
    const INCIDENTE_SALVAR = "incidente.salvar";
    const USUARIO_EXCLUIR = "usuario.excluir";
    const CLIENTE_VER = "cliente.ver";
    const CLIENTE_REENVIAR = "cliente.reenviar";
    const ENTREGA_GERAR = "entrega.gerar";
    const ENTREGA_CANCELAR = "entrega.cancelar";
    const CUPOM_SALVAR = "cupom.salvar";
    const CUPOM_REMOVER = "cupom.remover";
    const PROMOCAO_SALVAR = "promocao.salvar";
    const PROMOCAO_REMOVER = "promocao.remover";
    const AVALIACAO_MODERAR = "avaliacao.moderar";
    const AVALIACAO_RESPONDER = "avaliacao.responder";
    const DUVIDA_RESPONDER = "duvida.responder";
    const DUVIDA_RECUSAR = "duvida.recusar";
    const NEWSLETTER_EXPORTAR = "newsletter.exportar";
    const NEWSLETTER_DESCADASTRAR = "newsletter.descadastrar";
    const CAMPANHA_SALVAR = "campanha.salvar";
    const CAMPANHA_INICIAR = "campanha.iniciar";
    const CAMPANHA_CANCELAR = "campanha.cancelar";
    const FUNCIONALIDADE_SALVAR = "funcionalidade.salvar";
    const ACOES = [
        self::PRODUTO_PRECO => "Preço do produto alterado",
        self::PRODUTO_STATUS => "Situação do produto alterada",
        self::PRODUTO_CUSTO => "Custo do produto alterado",
        self::USUARIO_CADASTRO => "Usuário cadastrado",
        self::USUARIO_NOME => "Nome do usuário alterado",
        self::USUARIO_SENHA => "Senha do usuário alterada",
        self::USUARIO_2FA_ATIVAR => "Duas etapas ativadas",
        self::USUARIO_2FA_DESATIVAR => "Duas etapas desativadas",
        self::USUARIO_2FA_CODIGOS => "Códigos de recuperação gerados",
        self::USUARIO_ATIVO => "Usuário ativado ou desativado",
        self::USUARIO_PAPEL => "Papel do usuário alterado",
        self::CONTA_SALVAR => "Conta bancária salva",
        self::CONTA_REMOVER => "Conta bancária excluída",
        self::RECEBIMENTO_SALVAR => "Meio de pagamento salvo",
        self::RECEBIMENTO_REMOVER => "Meio de pagamento excluído",
        self::TRANSPORTADORA_SALVAR => "Transportadora salva",
        self::TRANSPORTADORA_REMOVER => "Transportadora excluída",
        self::PEDIDO_CONFIRMAR => "Pagamento do pedido confirmado",
        self::PEDIDO_CANCELAR => "Pedido cancelado",
        self::PEDIDO_ESTORNAR => "Estorno do pedido (manual ou pelo Mercado Pago)",
        self::PEDIDO_EXPORTAR => "Pedidos exportados em CSV",
        self::DEVOLUCAO_AVALIAR => "Devolução avaliada",
        self::DEVOLUCAO_ESTORNAR => "Estorno dos itens da devolução",
        self::DEVOLUCAO_TROCAR => "Pedido de troca criado",
        self::INCIDENTE_SALVAR => "Incidente de segurança salvo",
        self::USUARIO_EXCLUIR => "Conta excluída pelo titular",
        self::CLIENTE_VER => "Cliente consultado no painel",
        self::CLIENTE_REENVIAR => "Confirmação de e-mail reenviada ao cliente",
        self::ENTREGA_GERAR => "Etiqueta do Melhor Envio comprada",
        self::ENTREGA_CANCELAR => "Etiqueta do Melhor Envio cancelada",
        self::CUPOM_SALVAR => "Cupom salvo",
        self::CUPOM_REMOVER => "Cupom excluído",
        self::PROMOCAO_SALVAR => "Promoção automática salva",
        self::PROMOCAO_REMOVER => "Promoção automática excluída",
        self::AVALIACAO_MODERAR => "Avaliação moderada (aprovada ou recusada)",
        self::AVALIACAO_RESPONDER => "Resposta da loja a uma avaliação",
        self::DUVIDA_RESPONDER => "Resposta da loja a uma dúvida do produto",
        self::DUVIDA_RECUSAR => "Dúvida do produto recusada",
        self::NEWSLETTER_EXPORTAR => "Inscritos da newsletter exportados em CSV",
        self::NEWSLETTER_DESCADASTRAR => "Inscrito da newsletter descadastrado",
        self::CAMPANHA_SALVAR => "Campanha de e-mail salva",
        self::CAMPANHA_INICIAR => "Campanha de e-mail iniciada",
        self::CAMPANHA_CANCELAR => "Campanha de e-mail cancelada",
        self::FUNCIONALIDADE_SALVAR => "Funcionalidade ligada ou desligada"
    ];
    const ENTIDADE_PRODUTO = "produto";
    const ENTIDADE_USUARIO = "usuario";
    const ENTIDADE_CONTA = "conta";
    const ENTIDADE_RECEBIMENTO = "recebimento";
    const ENTIDADE_TRANSPORTADORA = "transportadora";
    const ENTIDADE_PEDIDO = "pedido";
    const ENTIDADE_DEVOLUCAO = "devolucao";
    const ENTIDADE_INCIDENTE = "incidente";
    const ENTIDADE_ENTREGA = "entrega";
    const ENTIDADE_CUPOM = "cupom";
    const ENTIDADE_PROMOCAO = "promocao";
    const ENTIDADE_AVALIACAO = "avaliacao";
    const ENTIDADE_DUVIDA = "duvida";
    const ENTIDADE_INSCRICAO = "inscricao";
    const ENTIDADE_CAMPANHA = "campanha";
    const ENTIDADE_FUNCIONALIDADE = "funcionalidade";
    const AUTOR_SISTEMA = "Sistema";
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

    /** Ação auditada (uma de ACOES). */
    public function getAcao() {
        return $this->acao;
    }

    /** Define a ação. */
    public function setAcao($acao) {
        $this->acao = $acao;
        return $this;
    }

    /** Entidade afetada (ENTIDADE_*). */
    public function getEntidade() {
        return $this->entidade;
    }

    /** Define a entidade. */
    public function setEntidade($entidade) {
        $this->entidade = $entidade;
        return $this;
    }

    /** Id do registro afetado. */
    public function getIdEntidade() {
        return $this->idEntidade;
    }

    /** Define o id do registro afetado. */
    public function setIdEntidade($idEntidade) {
        $this->idEntidade = $idEntidade;
        return $this;
    }

    /** Recorte do registro antes da mudança (JSON). */
    public function getAntes() {
        return $this->antes;
    }

    /** Define o recorte antes. */
    public function setAntes($antes) {
        $this->antes = $antes;
        return $this;
    }

    /** Recorte do registro depois da mudança (JSON). */
    public function getDepois() {
        return $this->depois;
    }

    /** Define o recorte depois. */
    public function setDepois($depois) {
        $this->depois = $depois;
        return $this;
    }

    /** IP de quem fez a ação. */
    public function getIp() {
        return $this->ip;
    }

    /** Define o IP. */
    public function setIp($ip) {
        $this->ip = $ip;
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

    /** Nome do autor (relacionamento, "Sistema" sem usuário). */
    public function getAutor() {
        return $this->autor;
    }

    /** Define o autor. */
    public function setAutor($autor) {
        $this->autor = $autor;
        return $this;
    }

    /** Indica se a lista sai sem o antes e o depois. */
    public function isResumido() {
        return $this->resumido;
    }

    /** Define o formato resumido. */
    public function setResumido($resumido) {
        $this->resumido = $resumido;
        return $this;
    }

    /** Confere se a ação é uma das registradas em ACOES. */
    public static function isAcaoValida($acao) {
        return is_string($acao) && isset(self::ACOES[$acao]);
    }

    /** Texto da ação para a tela; se desconhecida, devolve o próprio código. */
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

    /** Guarda o recorte do depois já codificado em JSON. */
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

    /** Transforma o recorte em JSON; null se vazio. */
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
