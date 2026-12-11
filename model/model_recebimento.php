<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\Dinheiro;
use Utils\MercadoPago;

/**
 * Meio de pagamento oferecido no checkout: o PIX com confirmação manual (TIPO_PIX_MANUAL), que precisa de uma conta bancária
 * ativa, o PIX automático pelo Mercado Pago (TIPO_PIX_AUTOMATICO), sem conta, que só vale com as credenciais no config.php,
 * e o cartão pelo Card Payment Brick do Mercado Pago (TIPO_CARTAO, E25), também sem conta, que exige o Access Token e a Public
 * Key, com as parcelas máximas e o valor mínimo da parcela. Reservado, sem implementação: 4 boleto; credenciais de gateway
 * ficam no config.php, nunca no banco.
 * resumido (não é coluna) limita o JSON ao que o cliente precisa para escolher.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ModelRecebimento implements JsonSerializable {

    const TIPO_PIX_MANUAL = 1;
    const TIPO_PIX_AUTOMATICO = 2;
    const TIPO_CARTAO = 3;
    const TIPOS = [
        self::TIPO_PIX_MANUAL => "PIX (confirmação manual)",
        self::TIPO_PIX_AUTOMATICO => "PIX automático (Mercado Pago)",
        self::TIPO_CARTAO => "Cartão (Mercado Pago)"
    ];
    const TAMANHO_NOME = 40;
    const TAMANHO_INSTRUCOES = 500;
    const ORDEM_MAXIMA = 99;
    // Expiração em minutos (E24): padrão e limites por tipo. O PIX do Mercado Pago aceita no mínimo 30 minutos.
    const EXPIRACAO_PIX_MANUAL = 120;
    const EXPIRACAO_PIX_AUTOMATICO = 30;
    const EXPIRACAO_MINIMA = 30;
    const EXPIRACAO_MAXIMA_PIX_MANUAL = 4320;
    const EXPIRACAO_MAXIMA_PIX_AUTOMATICO = 1440;
    // Cartão: o prazo vale para tentar outro cartão depois de uma recusa (e para a análise do provedor); 1 h por padrão.
    const EXPIRACAO_CARTAO = 60;
    const EXPIRACAO_MAXIMA_CARTAO = 1440;
    const DESCONTO_MAXIMO = 50;
    const PARCELAS_MINIMAS = 1;
    const PARCELAS_MAXIMAS = 12;

    private $id;
    private $tipo = self::TIPO_PIX_MANUAL;
    private $nome;
    private $instrucoes;
    private $ordem = 0;
    private $ativo = 0;
    private $idConta;
    private $expiracao = self::EXPIRACAO_PIX_MANUAL;
    private $desconto = "0.00";
    private $parcelas = 1;
    private $parcelaMinima = "0.00";

    // Não é coluna: JSON só com id, tipo e nome (GET /api/recebimentos, público).
    private $resumido = false;

    /** Id do meio de pagamento. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do meio de pagamento. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Tipo do meio de pagamento (TIPO_*). */
    public function getTipo() {
        return $this->tipo;
    }

    /** Define o tipo do meio de pagamento (TIPO_*). */
    public function setTipo($tipo) {
        $this->tipo = $tipo;
        return $this;
    }

    /** Nome do meio, exibido ao cliente. */
    public function getNome() {
        return $this->nome;
    }

    /** Define o nome do meio, exibido ao cliente. */
    public function setNome($nome) {
        $this->nome = $nome;
        return $this;
    }

    /** Instruções de pagamento mostradas ao cliente. */
    public function getInstrucoes() {
        return $this->instrucoes;
    }

    /** Define as instruções de pagamento mostradas ao cliente. */
    public function setInstrucoes($instrucoes) {
        $this->instrucoes = $instrucoes;
        return $this;
    }

    /** Posição no checkout (menor primeiro). */
    public function getOrdem() {
        return $this->ordem;
    }

    /** Define a posição no checkout (menor primeiro). */
    public function setOrdem($ordem) {
        $this->ordem = $ordem;
        return $this;
    }

    /** Indica se o meio está ativo no checkout (1) ou não (0). */
    public function getAtivo() {
        return $this->ativo;
    }

    /** Define se o meio está ativo no checkout (1) ou não (0). */
    public function setAtivo($ativo) {
        $this->ativo = $ativo;
        return $this;
    }

    /** Id da conta bancária que recebe o PIX manual (null nos outros tipos). */
    public function getIdConta() {
        return $this->idConta;
    }

    /** Define o id da conta bancária que recebe o PIX manual (null nos outros tipos). */
    public function setIdConta($idConta) {
        $this->idConta = $idConta;
        return $this;
    }

    /** Prazo para pagar, em minutos. */
    public function getExpiracao() {
        return $this->expiracao;
    }

    /** Define o prazo para pagar, em minutos. */
    public function setExpiracao($expiracao) {
        $this->expiracao = $expiracao;
        return $this;
    }

    /** Desconto do meio, em % sobre o subtotal cobrado. */
    public function getDesconto() {
        return $this->desconto;
    }

    /** Define o desconto do meio, em % sobre o subtotal cobrado. */
    public function setDesconto($desconto) {
        $this->desconto = $desconto;
        return $this;
    }

    /** Máximo de parcelas do cartão. */
    public function getParcelas() {
        return $this->parcelas;
    }

    /** Define o máximo de parcelas do cartão. */
    public function setParcelas($parcelas) {
        $this->parcelas = $parcelas;
        return $this;
    }

    /** Valor mínimo da parcela do cartão, em reais. */
    public function getParcelaMinima() {
        return $this->parcelaMinima;
    }

    /** Define o valor mínimo da parcela do cartão, em reais. */
    public function setParcelaMinima($parcelaMinima) {
        $this->parcelaMinima = $parcelaMinima;
        return $this;
    }

    /**
     * Desconto do meio em centésimos de ponto percentual (10,5% = 1050), para as contas em inteiros.
     */
    public function getDescontoCentesimos() {
        $centesimos = Dinheiro::paraCentavos((string) $this->desconto);
        if ($centesimos === null) {
            return 0;
        }
        return $centesimos;
    }

    /**
     * Limites de minutos da expiração do tipo informado: [mínimo, máximo].
     */
    public static function getLimitesExpiracao($tipo) {
        if ((int) $tipo === self::TIPO_PIX_AUTOMATICO) {
            return [self::EXPIRACAO_MINIMA, self::EXPIRACAO_MAXIMA_PIX_AUTOMATICO];
        }
        if ((int) $tipo === self::TIPO_CARTAO) {
            return [self::EXPIRACAO_MINIMA, self::EXPIRACAO_MAXIMA_CARTAO];
        }
        return [self::EXPIRACAO_MINIMA, self::EXPIRACAO_MAXIMA_PIX_MANUAL];
    }

    /** Indica se o JSON sai no formato resumido do checkout público. */
    public function isResumido() {
        return $this->resumido;
    }

    /** Define se o JSON sai no formato resumido do checkout público. */
    public function setResumido($resumido) {
        $this->resumido = $resumido;
        return $this;
    }

    /** Meio ativo no checkout (ativo = 1). */
    public function isAtivo() {
        return (int) $this->ativo === 1;
    }

    /** PIX com confirmação manual. */
    public function isPixManual() {
        return (int) $this->tipo === self::TIPO_PIX_MANUAL;
    }

    /** PIX automático (Mercado Pago). */
    public function isPixAutomatico() {
        return (int) $this->tipo === self::TIPO_PIX_AUTOMATICO;
    }

    /** Cartão de crédito ou débito (Mercado Pago). */
    public function isCartao() {
        return (int) $this->tipo === self::TIPO_CARTAO;
    }

    /**
     * Diz se o checkout poderia oferecer o meio com o mapa chave => ligada (F03): a funcionalidade dele efetiva e, no Mercado
     * Pago, as credenciais configuradas. Não olha o ativo nem a conta (veja isDisponivel).
     */
    public function isLigadoNoMapa($mapa) {
        $chave = ModelFuncionalidade::getChavePagamento($this->tipo);
        if ($chave === null || !ModelFuncionalidade::isEfetivaNoMapa($chave, $mapa)) {
            return false;
        }
        if ($this->isPixAutomatico() && !MercadoPago::isConfigurado()) {
            return false;
        }
        if ($this->isCartao() && !MercadoPago::isCartaoConfigurado()) {
            return false;
        }
        return true;
    }

    /**
     * Valor mínimo da parcela em centavos (0 = sem mínimo).
     */
    public function getParcelaMinimaCentavos() {
        $centavos = Dinheiro::paraCentavos((string) $this->parcelaMinima);
        if ($centavos === null || $centavos < 0) {
            return 0;
        }
        return $centavos;
    }

    /**
     * Parcelas que o cartão aceita para um total em centavos: o máximo do meio, limitado para nenhuma parcela ficar abaixo do
     * valor mínimo; sempre pelo menos 1. É o maxInstallments do Brick e o que o servidor confere.
     */
    public function getParcelasPermitidas($totalCentavos) {
        $parcelas = max(self::PARCELAS_MINIMAS, min(self::PARCELAS_MAXIMAS, (int) $this->parcelas));
        $minima = $this->getParcelaMinimaCentavos();
        if ($minima > 0) {
            $parcelas = min($parcelas, intdiv(max(0, (int) $totalCentavos), $minima));
        }
        return max(self::PARCELAS_MINIMAS, $parcelas);
    }

    /**
     * Tipos que já funcionam no checkout (os reservados ainda não podem ser cadastrados).
     */
    public static function isTipoValido($tipo) {
        return is_int($tipo) && isset(self::TIPOS[$tipo]);
    }

    /** Texto do tipo do meio de pagamento (null se desconhecido). */
    public function getTipoDescricao() {
        if (isset(self::TIPOS[(int) $this->tipo])) {
            return self::TIPOS[(int) $this->tipo];
        }
        return null;
    }

    /**
     * Pode ser escolhido no checkout: ativo e, no PIX manual, com a conta (já carregada) ativa; no automático, com o Mercado
     * Pago configurado.
     */
    public function isDisponivel($conta) {
        if (!$this->isAtivo()) {
            return false;
        }
        if ($this->isPixAutomatico()) {
            return MercadoPago::isConfigurado();
        }
        if ($this->isCartao()) {
            return MercadoPago::isCartaoConfigurado();
        }
        if ($this->isPixManual()) {
            return $conta !== null && (int) $conta->getId() === (int) $this->idConta && $conta->isAtivo();
        }
        return true;
    }

    /**
     * Recorte para a auditoria (mapa campo => valor): nome, situação, a conta ligada, a expiração, o desconto e as parcelas.
     */
    public function getRecorteAuditoria() {
        $idConta = null;
        if ($this->idConta !== null) {
            $idConta = (int) $this->idConta;
        }
        return [
            "nome" => $this->nome,
            "ativo" => $this->isAtivo(),
            "idConta" => $idConta,
            "expiracao" => (int) $this->expiracao,
            "desconto" => $this->getDescontoJson(),
            "parcelas" => (int) $this->parcelas,
            "parcelaMinima" => $this->getParcelaMinimaJson()
        ];
    }

    /** Desconto em % (duas casas) para o JSON. */
    private function getDescontoJson() {
        return Dinheiro::paraDecimal($this->getDescontoCentesimos());
    }

    /** Valor mínimo da parcela, em reais, para o JSON. */
    private function getParcelaMinimaJson() {
        return Dinheiro::paraDecimal($this->getParcelaMinimaCentavos());
    }

    /**
     * Formato da API: painel completo ({id, tipo, tipoDescricao, nome, instrucoes, ordem, ativo, idConta, expiracao, desconto, parcelas, parcelaMinima})
     * ou, resumido (checkout público), só {id, tipo, nome, desconto, expiracao} e, no cartão, parcelas e parcelaMinima.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        if ($this->resumido) {
            $json = [
                "id" => (int) $this->id,
                "tipo" => (int) $this->tipo,
                "nome" => $this->nome,
                "desconto" => $this->getDescontoJson(),
                "expiracao" => (int) $this->expiracao
            ];
            if ($this->isCartao()) {
                $json["parcelas"] = (int) $this->parcelas;
                $json["parcelaMinima"] = $this->getParcelaMinimaJson();
            }
            return $json;
        }
        $idConta = null;
        if ($this->idConta !== null) {
            $idConta = (int) $this->idConta;
        }
        return [
            "id" => (int) $this->id,
            "tipo" => (int) $this->tipo,
            "tipoDescricao" => $this->getTipoDescricao(),
            "nome" => $this->nome,
            "instrucoes" => $this->instrucoes,
            "ordem" => (int) $this->ordem,
            "ativo" => $this->isAtivo(),
            "idConta" => $idConta,
            "expiracao" => (int) $this->expiracao,
            "desconto" => $this->getDescontoJson(),
            "parcelas" => (int) $this->parcelas,
            "parcelaMinima" => $this->getParcelaMinimaJson()
        ];
    }

}
