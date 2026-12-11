<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\DateUtils;
use Utils\Dinheiro;

/**
 * Cupom de desconto (E52): código único em maiúsculas, tipo (percentual, valor fixo ou frete grátis), compra mínima, validade
 * em datas inclusivas, limites de uso (total e por cliente; contam os resgates ativos), só primeira compra e se acumula com a
 * promoção. Sem acumular vale o maior desconto (D27): o do cupom sobre o preço normal ou o das promoções.
 * usos e a prévia (desconto calculado sobre um carrinho) não são colunas.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ModelCupom implements JsonSerializable {

    const TIPO_PERCENTUAL = 1;
    const TIPO_VALOR = 2;
    const TIPO_FRETE = 3;
    const TIPOS = [
        self::TIPO_PERCENTUAL => "Percentual",
        self::TIPO_VALOR => "Valor fixo",
        self::TIPO_FRETE => "Frete grátis"
    ];
    // Situação calculada (não é coluna), na ordem em que é conferida.
    const SITUACAO_INATIVO = "inativo";
    const SITUACAO_AGENDADO = "agendado";
    const SITUACAO_VENCIDO = "vencido";
    const SITUACAO_ESGOTADO = "esgotado";
    const SITUACAO_ATIVO = "ativo";
    const SITUACOES = [
        self::SITUACAO_ATIVO => "Ativo",
        self::SITUACAO_AGENDADO => "Agendado",
        self::SITUACAO_VENCIDO => "Vencido",
        self::SITUACAO_ESGOTADO => "Esgotado",
        self::SITUACAO_INATIVO => "Inativo"
    ];
    const TAMANHO_CODIGO = 30;
    // Percentual em centésimos de ponto (90% = 9000): o cupom nunca zera a compra.
    const PERCENTUAL_MAXIMO = 9000;
    const LIMITE_MAXIMO = 1000000;

    private $id;
    private $codigo;
    private $tipo = self::TIPO_PERCENTUAL;
    private $valor = "0.00";
    private $minimo = "0.00";
    private $inicio;
    private $fim;
    private $limiteTotal;
    private $limiteCliente;
    private $primeiraCompra = 0;
    private $acumula = 0;
    private $ativo = 1;
    private $criadoEm;
    private $atualizadoEm;

    // Não são colunas: resgates ativos (lista do painel) e a prévia calculada por calcularPrevia.
    private $usos = 0;
    private $previa = false;
    private $descontoCentavos = 0;
    private $substituiPromocao = false;
    private $promocaoCentavos = 0;

    /** Id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Código do cupom, em maiúsculas. */
    public function getCodigo() {
        return $this->codigo;
    }

    /** Define o código do cupom. */
    public function setCodigo($codigo) {
        $this->codigo = $codigo;
        return $this;
    }

    /** Tipo (TIPO_*). */
    public function getTipo() {
        return $this->tipo;
    }

    /** Define o tipo (TIPO_*). */
    public function setTipo($tipo) {
        $this->tipo = $tipo;
        return $this;
    }

    /** Valor do desconto (percentual ou reais, conforme o tipo). */
    public function getValor() {
        return $this->valor;
    }

    /** Define o valor do desconto. */
    public function setValor($valor) {
        $this->valor = $valor;
        return $this;
    }

    /** Compra mínima em reais. */
    public function getMinimo() {
        return $this->minimo;
    }

    /** Define a compra mínima. */
    public function setMinimo($minimo) {
        $this->minimo = $minimo;
        return $this;
    }

    /** Data de início. */
    public function getInicio() {
        return $this->inicio;
    }

    /** Define a data de início. */
    public function setInicio($inicio) {
        $this->inicio = $inicio;
        return $this;
    }

    /** Data de fim. */
    public function getFim() {
        return $this->fim;
    }

    /** Define a data de fim. */
    public function setFim($fim) {
        $this->fim = $fim;
        return $this;
    }

    /** Limite total de usos (vazio = sem limite). */
    public function getLimiteTotal() {
        return $this->limiteTotal;
    }

    /** Define o limite total de usos. */
    public function setLimiteTotal($limiteTotal) {
        $this->limiteTotal = $limiteTotal;
        return $this;
    }

    /** Limite de usos por cliente (vazio = sem limite). */
    public function getLimiteCliente() {
        return $this->limiteCliente;
    }

    /** Define o limite de usos por cliente. */
    public function setLimiteCliente($limiteCliente) {
        $this->limiteCliente = $limiteCliente;
        return $this;
    }

    /** Indica se vale só na primeira compra. */
    public function getPrimeiraCompra() {
        return $this->primeiraCompra;
    }

    /** Define se vale só na primeira compra. */
    public function setPrimeiraCompra($primeiraCompra) {
        $this->primeiraCompra = $primeiraCompra;
        return $this;
    }

    /** Indica se acumula com promoção. */
    public function getAcumula() {
        return $this->acumula;
    }

    /** Define se acumula com promoção. */
    public function setAcumula($acumula) {
        $this->acumula = $acumula;
        return $this;
    }

    /** Indica se está ativo. */
    public function getAtivo() {
        return $this->ativo;
    }

    /** Define se está ativo. */
    public function setAtivo($ativo) {
        $this->ativo = $ativo;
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

    /** Quantidade de resgates ativos (não é coluna). */
    public function getUsos() {
        return $this->usos;
    }

    /** Define os usos ativos do cupom (não é coluna). */
    public function setUsos($usos) {
        $this->usos = (int) $usos;
        return $this;
    }

    /** Desconto em centavos. */
    public function getDescontoCentavos() {
        return $this->descontoCentavos;
    }

    /** Indica se o cupom substitui a promoção na prévia. */
    public function isSubstituiPromocao() {
        return $this->substituiPromocao;
    }

    /** Cupom ligado pelo administrador. */
    public function isAtivo() {
        return (int) $this->ativo === 1;
    }

    /** Cupom que soma com a promoção. */
    public function isAcumula() {
        return (int) $this->acumula === 1;
    }

    /** Cupom só para a primeira compra do cliente. */
    public function isPrimeiraCompra() {
        return (int) $this->primeiraCompra === 1;
    }

    /** Cupom do tipo frete grátis. */
    public function isFreteGratis() {
        return (int) $this->tipo === self::TIPO_FRETE;
    }

    /** Confere se o tipo do cupom é conhecido. */
    public static function isTipoValido($tipo) {
        return is_int($tipo) && isset(self::TIPOS[$tipo]);
    }

    /**
     * Código digitado no formato guardado: sem espaços nas pontas e em maiúsculas; null se não for texto.
     */
    public static function normalizarCodigo($codigo) {
        if (!is_string($codigo)) {
            return null;
        }
        return strtoupper(trim($codigo));
    }

    /**
     * Código válido: 3 a 30 caracteres entre A-Z, 0-9 e hífen (já normalizado).
     */
    public static function isCodigoValido($codigo) {
        return is_string($codigo) && preg_match("/^[A-Z0-9-]{3," . self::TAMANHO_CODIGO . "}$/", $codigo) === 1;
    }

    /** Texto do tipo; null se desconhecido. */
    public function getTipoDescricao() {
        if (isset(self::TIPOS[(int) $this->tipo])) {
            return self::TIPOS[(int) $this->tipo];
        }
        return null;
    }

    /** Compra mínima em centavos. */
    public function getMinimoCentavos() {
        return (int) Dinheiro::paraCentavos($this->minimo);
    }

    /**
     * Situação no dia (AAAA-MM-DD) com os usos ativos informados: inativo, agendado (antes do início), vencido (depois do
     * fim), esgotado (usos no limite total) ou ativo, nesta ordem.
     */
    public function getSituacao($hoje, $usos) {
        if (!$this->isAtivo()) {
            return self::SITUACAO_INATIVO;
        }
        if ($this->inicio !== null && $hoje < $this->inicio) {
            return self::SITUACAO_AGENDADO;
        }
        if ($this->fim !== null && $hoje > $this->fim) {
            return self::SITUACAO_VENCIDO;
        }
        if ($this->limiteTotal !== null && (int) $usos >= (int) $this->limiteTotal) {
            return self::SITUACAO_ESGOTADO;
        }
        return self::SITUACAO_ATIVO;
    }

    /**
     * Desconto do cupom sobre uma base em centavos: percentual (arredondado ao centavo, metade para cima) ou o valor fixo
     * limitado à base. Frete grátis não desconta dos produtos (0).
     */
    public function calcularSobre($baseCentavos) {
        if ((int) $this->tipo === self::TIPO_PERCENTUAL) {
            return Dinheiro::percentual($baseCentavos, Dinheiro::paraCentavos($this->valor));
        }
        if ((int) $this->tipo === self::TIPO_VALOR) {
            return min((int) Dinheiro::paraCentavos($this->valor), (int) $baseCentavos);
        }
        return 0;
    }

    /**
     * Prévia do desconto sobre a compra (centavos). Acumula: vale sobre o cobrado e soma com a promoção; senão (D27) vale
     * sobre o bruto e só se superar o desconto das promoções, substituindo-as; do contrário o desconto é 0.
     */
    public function calcularPrevia($brutoCentavos, $cobradoCentavos) {
        $this->previa = true;
        $this->substituiPromocao = false;
        $this->promocaoCentavos = max(0, (int) $brutoCentavos - (int) $cobradoCentavos);
        if ($this->isAcumula() || $this->isFreteGratis()) {
            $this->descontoCentavos = $this->calcularSobre($cobradoCentavos);
            return $this;
        }
        $desconto = $this->calcularSobre($brutoCentavos);
        $this->descontoCentavos = 0;
        if ($desconto > $this->promocaoCentavos) {
            $this->descontoCentavos = $desconto;
            $this->substituiPromocao = $this->promocaoCentavos > 0;
        }
        return $this;
    }

    /**
     * Recorte para a auditoria (mapa campo => valor): as regras do cupom.
     */
    public function getRecorteAuditoria() {
        return [
            "codigo" => $this->codigo,
            "tipo" => $this->getTipoDescricao(),
            "valor" => $this->valor,
            "minimo" => $this->minimo,
            "inicio" => $this->inicio,
            "fim" => $this->fim,
            "limiteTotal" => $this->getInteiroOuNulo($this->limiteTotal),
            "limiteCliente" => $this->getInteiroOuNulo($this->limiteCliente),
            "primeiraCompra" => $this->getSimNao($this->isPrimeiraCompra()),
            "acumula" => $this->getSimNao($this->isAcumula()),
            "ativo" => $this->getSimNao($this->isAtivo())
        ];
    }

    /** Converte o booleano em Sim ou Não para a auditoria. */
    private function getSimNao($valor) {
        if ($valor) {
            return "Sim";
        }
        return "Não";
    }

    /** Converte em inteiro, mantendo null. */
    private function getInteiroOuNulo($valor) {
        if ($valor === null) {
            return null;
        }
        return (int) $valor;
    }

    /**
     * Formato da API. Prévia (carrinho/checkout): só o código, o tipo e o desconto calculado (em reais), se substitui a
     * promoção e se dá frete grátis. Painel: as regras, os usos ativos e a situação de hoje.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        if ($this->previa) {
            return [
                "codigo" => $this->codigo,
                "tipo" => (int) $this->tipo,
                "tipoDescricao" => $this->getTipoDescricao(),
                "desconto" => Dinheiro::paraDecimal($this->descontoCentavos),
                "freteGratis" => $this->isFreteGratis(),
                "acumula" => $this->isAcumula(),
                "substituiPromocao" => $this->substituiPromocao,
                "descontoPromocao" => Dinheiro::paraDecimal($this->promocaoCentavos)
            ];
        }
        $situacao = $this->getSituacao(DateUtils::currentDate(), $this->usos);
        return [
            "id" => (int) $this->id,
            "codigo" => $this->codigo,
            "tipo" => (int) $this->tipo,
            "tipoDescricao" => $this->getTipoDescricao(),
            "valor" => Dinheiro::paraDecimal(Dinheiro::paraCentavos($this->valor)),
            "minimo" => Dinheiro::paraDecimal(Dinheiro::paraCentavos($this->minimo)),
            "inicio" => $this->inicio,
            "fim" => $this->fim,
            "limiteTotal" => $this->getInteiroOuNulo($this->limiteTotal),
            "limiteCliente" => $this->getInteiroOuNulo($this->limiteCliente),
            "primeiraCompra" => $this->isPrimeiraCompra(),
            "acumula" => $this->isAcumula(),
            "ativo" => $this->isAtivo(),
            "usos" => (int) $this->usos,
            "situacao" => $situacao,
            "situacaoDescricao" => self::SITUACOES[$situacao],
            "atualizadoEm" => $this->atualizadoEm
        ];
    }

}
