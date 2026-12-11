<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\DateUtils;
use Utils\Dinheiro;

/**
 * Etiqueta do Melhor Envio de um pedido (E29). Gravada em situação GERANDO na transação com o pedido travado (uma ativa por
 * pedido); o fluxo carrinho → compra (saldo da carteira) → geração roda depois do commit e cada passo muda a situação por
 * UPDATE condicional (PersistenciaEntrega::transicionar). Falha guarda o passo concluído, e o "Tentar novamente" continua dali
 * sem comprar duas vezes. Não são colunas: eventos (ModelRastreio[], null = não carregados), painel (formato do painel) e
 * situacaoProvedor/ocorridos (a situação lida agora no Melhor Envio, já traduzida para SITUACAO_*, e os eventos dela).
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ModelEntrega implements JsonSerializable {

    const SITUACAO_GERANDO = 1;
    const SITUACAO_CARRINHO = 2;
    const SITUACAO_PAGA = 3;
    const SITUACAO_GERADA = 4;
    const SITUACAO_IMPRESSA = 5;
    const SITUACAO_POSTADA = 6;
    const SITUACAO_ENTREGUE = 7;
    const SITUACAO_CANCELADA = 8;
    const SITUACAO_FALHA = 9;
    const SITUACOES = [
        self::SITUACAO_GERANDO => "Gerando a etiqueta",
        self::SITUACAO_CARRINHO => "No carrinho do Melhor Envio",
        self::SITUACAO_PAGA => "Etiqueta paga",
        self::SITUACAO_GERADA => "Etiqueta gerada",
        self::SITUACAO_IMPRESSA => "Etiqueta impressa",
        self::SITUACAO_POSTADA => "Postada",
        self::SITUACAO_ENTREGUE => "Entregue",
        self::SITUACAO_CANCELADA => "Cancelada",
        self::SITUACAO_FALHA => "Falha ao gerar"
    ];
    // Passos do fluxo (o último concluído fica em passo): 1 gravada, 2 no carrinho, 3 paga, 4 gerada.
    const PASSO_GRAVADA = 1;
    const PASSO_CARRINHO = 2;
    const PASSO_PAGA = 3;
    const PASSO_GERADA = 4;
    const FALHAS = [
        self::PASSO_GRAVADA => "Não foi possível pôr a etiqueta no carrinho do Melhor Envio (confira os dados legais da loja e o endereço).",
        self::PASSO_CARRINHO => "Não foi possível comprar a etiqueta no Melhor Envio (confira o saldo da carteira).",
        self::PASSO_PAGA => "A etiqueta foi paga, mas o Melhor Envio não a gerou ainda."
    ];
    // Situação do Melhor Envio (status da etiqueta) => SITUACAO_*; as demais (received, undelivered...) só viram evento.
    const STATUS_PROVEDOR = [
        "pending" => self::SITUACAO_CARRINHO,
        "released" => self::SITUACAO_PAGA,
        "generated" => self::SITUACAO_GERADA,
        "posted" => self::SITUACAO_POSTADA,
        "delivered" => self::SITUACAO_ENTREGUE,
        "canceled" => self::SITUACAO_CANCELADA,
        "cancelled" => self::SITUACAO_CANCELADA,
        "expired" => self::SITUACAO_CANCELADA
    ];
    const ACAO_TENTAR = "tentar";
    const ACAO_IMPRIMIR = "imprimir";
    const ACAO_CANCELAR = "cancelar";
    const ACAO_RASTREAR = "rastrear";
    // Consulta do rastreio sem tarefa agendada: intervalo mínimo na tela do cliente e no botão do painel.
    const SEGUNDOS_CONSULTA = 300;
    const SEGUNDOS_CONSULTA_PAINEL = 10;
    // Fluxo parado há mais que isto (a requisição caiu no meio) pode ser retomado ou cancelado.
    const SEGUNDOS_TRAVADA = 120;
    const TAMANHO_EXTERNO = 64;
    const TAMANHO_PROTOCOLO = 40;
    const TAMANHO_TRANSPORTADORA = 100;
    const TAMANHO_ETIQUETA = 255;

    private $id;
    private $idPedido;
    private $idUsuario;
    private $externo;
    private $protocolo;
    private $servico;
    private $transportadora;
    private $custo;
    private $situacao = self::SITUACAO_GERANDO;
    private $passo = self::PASSO_GRAVADA;
    private $rastreio;
    private $etiqueta;
    private $consultadoEm;
    private $criadoEm;
    private $atualizadoEm;

    // Relacionamentos e leitura no provedor: não são colunas.
    private $eventos = null;
    private $painel = false;
    private $situacaoProvedor = null;
    private $ocorridos = [];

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

    /** Id da etiqueta no Melhor Envio. */
    public function getExterno() {
        return $this->externo;
    }

    /** Define o id da etiqueta no Melhor Envio. */
    public function setExterno($externo) {
        $this->externo = $externo;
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

    /** Id do serviço no Melhor Envio. */
    public function getServico() {
        return $this->servico;
    }

    /** Define o serviço no Melhor Envio. */
    public function setServico($servico) {
        $this->servico = $servico;
        return $this;
    }

    /** Transportadora e serviço do pedido. */
    public function getTransportadora() {
        return $this->transportadora;
    }

    /** Define a transportadora e o serviço. */
    public function setTransportadora($transportadora) {
        $this->transportadora = $transportadora;
        return $this;
    }

    /** Custo da etiqueta em reais. */
    public function getCusto() {
        return $this->custo;
    }

    /** Define o custo da etiqueta. */
    public function setCusto($custo) {
        $this->custo = $custo;
        return $this;
    }

    /** Situação da entrega (SITUACAO_*). */
    public function getSituacao() {
        return $this->situacao;
    }

    /** Define a situação da entrega. */
    public function setSituacao($situacao) {
        $this->situacao = $situacao;
        return $this;
    }

    /** Último passo concluído (PASSO_*). */
    public function getPasso() {
        return $this->passo;
    }

    /** Define o último passo concluído. */
    public function setPasso($passo) {
        $this->passo = $passo;
        return $this;
    }

    /** Código de rastreio. */
    public function getRastreio() {
        return $this->rastreio;
    }

    /** Define o código de rastreio. */
    public function setRastreio($rastreio) {
        $this->rastreio = $rastreio;
        return $this;
    }

    /** URL de impressão da etiqueta. */
    public function getEtiqueta() {
        return $this->etiqueta;
    }

    /** Define a URL da etiqueta. */
    public function setEtiqueta($etiqueta) {
        $this->etiqueta = $etiqueta;
        return $this;
    }

    /** Data e hora da última consulta ao provedor. */
    public function getConsultadoEm() {
        return $this->consultadoEm;
    }

    /** Define a data da última consulta. */
    public function setConsultadoEm($consultadoEm) {
        $this->consultadoEm = $consultadoEm;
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

    /** Eventos de rastreio (não é coluna). */
    public function getEventos() {
        return $this->eventos;
    }

    /** Define os eventos de rastreio. */
    public function setEventos($eventos) {
        $this->eventos = $eventos;
        return $this;
    }

    /** Indica se o formato é o do painel. */
    public function isPainel() {
        return $this->painel;
    }

    /** Define o formato do painel. */
    public function setPainel($painel) {
        $this->painel = $painel;
        return $this;
    }

    /** Situação lida no provedor (não é coluna). */
    public function getSituacaoProvedor() {
        return $this->situacaoProvedor;
    }

    /** Define a situação lida no provedor. */
    public function setSituacaoProvedor($situacaoProvedor) {
        $this->situacaoProvedor = $situacaoProvedor;
        return $this;
    }

    /** Eventos lidos do Melhor Envio (não é coluna). */
    public function getOcorridos() {
        return $this->ocorridos;
    }

    /** Define os eventos lidos do Melhor Envio. */
    public function setOcorridos($ocorridos) {
        $this->ocorridos = $ocorridos;
        return $this;
    }

    /** Custo da etiqueta em centavos; null se não definido. */
    public function getCustoCentavos() {
        if ($this->custo === null) {
            return null;
        }
        return Dinheiro::paraCentavos((string) $this->custo);
    }

    /** Confere se a situação atual está na lista informada. */
    public function isSituacao($situacoes) {
        return in_array((int) $this->situacao, $situacoes, true);
    }

    /** Etiqueta não cancelada. */
    public function isAtiva() {
        return (int) $this->situacao !== self::SITUACAO_CANCELADA;
    }

    /**
     * O fluxo (carrinho → compra → geração) está rodando agora em alguma requisição.
     */
    public function isEmAndamento() {
        return $this->isSituacao([self::SITUACAO_GERANDO, self::SITUACAO_CARRINHO, self::SITUACAO_PAGA]) && !$this->isTravada();
    }

    /**
     * Fluxo parado no meio há mais de SEGUNDOS_TRAVADA (a requisição que o rodava caiu): pode ser retomado.
     */
    public function isTravada() {
        if (!$this->isSituacao([self::SITUACAO_GERANDO, self::SITUACAO_CARRINHO, self::SITUACAO_PAGA]) || !is_string($this->atualizadoEm)) {
            return false;
        }
        $limite = date(DateUtils::FORMATO_DATA_HORA, time() - self::SEGUNDOS_TRAVADA);
        return $this->atualizadoEm <= $limite;
    }

    /**
     * "Tentar novamente": falha ou fluxo travado continuam do passo concluído.
     */
    public function isRetomavel() {
        return (int) $this->situacao === self::SITUACAO_FALHA || $this->isTravada();
    }

    /**
     * Só antes da postagem e com o fluxo parado (nunca no meio de uma compra).
     */
    public function isCancelavel() {
        return $this->isSituacao([self::SITUACAO_GERADA, self::SITUACAO_IMPRESSA]) || $this->isRetomavel();
    }

    /** Gerada ou já impressa: o PDF pode ser pedido. */
    public function isImprimivel() {
        return $this->isSituacao([self::SITUACAO_GERADA, self::SITUACAO_IMPRESSA]);
    }

    /**
     * Já está no Melhor Envio, paga e ainda não entregue: o rastreio pode mudar.
     */
    public function isConsultavel() {
        return $this->externo !== null && $this->isSituacao([self::SITUACAO_PAGA, self::SITUACAO_GERADA, self::SITUACAO_IMPRESSA, self::SITUACAO_POSTADA]);
    }

    /**
     * Ações permitidas no painel agora (o servidor confere de novo com o pedido travado).
     */
    public function getAcoes() {
        $acoes = [];
        if ($this->isRetomavel()) {
            $acoes[] = self::ACAO_TENTAR;
        }
        if ($this->isImprimivel()) {
            $acoes[] = self::ACAO_IMPRIMIR;
        }
        if ($this->isConsultavel()) {
            $acoes[] = self::ACAO_RASTREAR;
        }
        if ($this->isCancelavel()) {
            $acoes[] = self::ACAO_CANCELAR;
        }
        return $acoes;
    }

    /**
     * Ordem da situação para só andar para a frente com o que vem do provedor: impressa vale como gerada; a falha vale o passo
     * concluído; cancelada e entregue são finais.
     */
    public function getOrdem() {
        $situacao = (int) $this->situacao;
        if ($situacao === self::SITUACAO_FALHA) {
            return (int) $this->passo;
        }
        if ($situacao === self::SITUACAO_IMPRESSA) {
            return self::SITUACAO_GERADA;
        }
        return $situacao;
    }

    /** Entregue ou cancelada: nada mais muda. */
    public function isFinal() {
        return $this->isSituacao([self::SITUACAO_ENTREGUE, self::SITUACAO_CANCELADA]);
    }

    /** Texto da situação; vazio se desconhecida. */
    public function getSituacaoDescricao() {
        if (isset(self::SITUACOES[(int) $this->situacao])) {
            return self::SITUACOES[(int) $this->situacao];
        }
        return "";
    }

    /** Mensagem do passo que falhou; null se não está em falha. */
    public function getMensagemFalha() {
        if ((int) $this->situacao !== self::SITUACAO_FALHA || !isset(self::FALHAS[(int) $this->passo])) {
            return null;
        }
        return self::FALHAS[(int) $this->passo];
    }

    /** Traduz o status do Melhor Envio para SITUACAO_*; null se não mapeado. */
    public static function getSituacaoDoStatus($status) {
        if (is_string($status) && isset(self::STATUS_PROVEDOR[$status])) {
            return self::STATUS_PROVEDOR[$status];
        }
        return null;
    }

    /**
     * Recorte da auditoria (gerar e cancelar etiqueta): pedido, serviço e custo; nunca dado do destinatário.
     */
    public function getRecorteAuditoria() {
        $custo = null;
        $centavos = $this->getCustoCentavos();
        if ($centavos !== null) {
            $custo = Dinheiro::paraDecimal($centavos);
        }
        return [
            "pedido" => (int) $this->idPedido,
            "servico" => trim((int) $this->servico . " " . (string) $this->transportadora),
            "custo" => $custo,
            "situacao" => $this->getSituacaoDescricao()
        ];
    }

    /**
     * Cliente: situação, transportadora, rastreio e eventos. Painel: também o custo, o protocolo, a URL da etiqueta, a falha e
     * as ações. O id no Melhor Envio não sai.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $json = [
            "situacao" => (int) $this->situacao,
            "situacaoDescricao" => $this->getSituacaoDescricao(),
            "transportadora" => $this->transportadora,
            "rastreio" => $this->rastreio,
            "consultavel" => $this->isConsultavel()
        ];
        if ($this->eventos !== null) {
            $json["eventos"] = $this->eventos;
        }
        if (!$this->painel) {
            return $json;
        }
        $custo = null;
        $centavos = $this->getCustoCentavos();
        if ($centavos !== null) {
            $custo = Dinheiro::paraDecimal($centavos);
        }
        return $json + [
            "id" => (int) $this->id,
            "servico" => (int) $this->servico,
            "protocolo" => $this->protocolo,
            "custo" => $custo,
            "passo" => (int) $this->passo,
            "falha" => $this->getMensagemFalha(),
            "etiquetaUrl" => $this->etiqueta,
            "acoes" => $this->getAcoes(),
            "consultadoEm" => $this->consultadoEm,
            "criadoEm" => $this->criadoEm,
            "atualizadoEm" => $this->atualizadoEm
        ];
    }

}
