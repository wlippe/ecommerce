<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\DateUtils;
use Utils\Dinheiro;

/**
 * Promoção automática (E53): vale sem código, só pelo carrinho. Tipos: 1 leve N pague M (as unidades mais baratas saem grátis),
 * 2 percentual numa categoria, 3 frete grátis acima de um valor e 4 combo (percentual em duas categorias levadas juntas).
 * Validade em datas inclusivas. O cálculo por linha do carrinho fica aqui; a escolha entre promoções e o total, no ModelDesconto.
 * categoria, combo e a parte do desconto já aplicada (descontoCentavos) não são colunas.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ModelPromocao implements JsonSerializable {

    const TIPO_LEVE = 1;
    const TIPO_PERCENTUAL = 2;
    const TIPO_FRETE = 3;
    const TIPO_COMBO = 4;
    const TIPOS = [
        self::TIPO_LEVE => "Leve N pague M",
        self::TIPO_PERCENTUAL => "Percentual por categoria",
        self::TIPO_FRETE => "Frete grátis",
        self::TIPO_COMBO => "Combo de categorias"
    ];
    const SITUACAO_INATIVA = "inativa";
    const SITUACAO_AGENDADA = "agendada";
    const SITUACAO_VENCIDA = "vencida";
    const SITUACAO_ATIVA = "ativa";
    const SITUACOES = [
        self::SITUACAO_ATIVA => "Ativa",
        self::SITUACAO_AGENDADA => "Agendada",
        self::SITUACAO_VENCIDA => "Vencida",
        self::SITUACAO_INATIVA => "Inativa"
    ];
    const TAMANHO_NOME = 60;
    // Percentual em centésimos de ponto (90% = 9000).
    const PERCENTUAL_MAXIMO = 9000;
    const COMPRE_MAXIMO = 10;
    const ORDEM_MAXIMA = 9999;

    private $id;
    private $nome;
    private $tipo = self::TIPO_LEVE;
    private $idCategoria;
    private $idCombo;
    private $compre;
    private $pague;
    private $percentual;
    private $minimo = "0.00";
    private $inicio;
    private $fim;
    private $ativo = 1;
    private $ordem = 0;
    private $criadoEm;
    private $atualizadoEm;

    // Não são colunas: nomes das categorias (lista do painel) e o desconto que coube a esta promoção na última conta.
    private $categoria;
    private $combo;
    private $descontoCentavos = 0;

    /** Id da promoção. */
    public function getId() {
        return $this->id;
    }

    /** Define o id da promoção. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Nome da promoção. */
    public function getNome() {
        return $this->nome;
    }

    /** Define o nome da promoção. */
    public function setNome($nome) {
        $this->nome = $nome;
        return $this;
    }

    /** Tipo da promoção (TIPO_*). */
    public function getTipo() {
        return $this->tipo;
    }

    /** Define o tipo da promoção (TIPO_*). */
    public function setTipo($tipo) {
        $this->tipo = $tipo;
        return $this;
    }

    /** Id da categoria a que a promoção se aplica (null: qualquer). */
    public function getIdCategoria() {
        return $this->idCategoria;
    }

    /** Define o id da categoria a que a promoção se aplica (null: qualquer). */
    public function setIdCategoria($idCategoria) {
        $this->idCategoria = $idCategoria;
        return $this;
    }

    /** Id da segunda categoria do combo (null fora do combo). */
    public function getIdCombo() {
        return $this->idCombo;
    }

    /** Define o id da segunda categoria do combo (null fora do combo). */
    public function setIdCombo($idCombo) {
        $this->idCombo = $idCombo;
        return $this;
    }

    /** Quantidade levada no leve N pague M. */
    public function getCompre() {
        return $this->compre;
    }

    /** Define a quantidade levada no leve N pague M. */
    public function setCompre($compre) {
        $this->compre = $compre;
        return $this;
    }

    /** Quantidade paga no leve N pague M. */
    public function getPague() {
        return $this->pague;
    }

    /** Define a quantidade paga no leve N pague M. */
    public function setPague($pague) {
        $this->pague = $pague;
        return $this;
    }

    /** Percentual de desconto (percentual e combo), em %. */
    public function getPercentual() {
        return $this->percentual;
    }

    /** Define o percentual de desconto (percentual e combo), em %. */
    public function setPercentual($percentual) {
        $this->percentual = $percentual;
        return $this;
    }

    /** Valor mínimo dos produtos para a promoção valer, em reais. */
    public function getMinimo() {
        return $this->minimo;
    }

    /** Define o valor mínimo dos produtos para a promoção valer, em reais. */
    public function setMinimo($minimo) {
        $this->minimo = $minimo;
        return $this;
    }

    /** Primeiro dia de validade (AAAA-MM-DD; null: sem início). */
    public function getInicio() {
        return $this->inicio;
    }

    /** Define o primeiro dia de validade (AAAA-MM-DD; null: sem início). */
    public function setInicio($inicio) {
        $this->inicio = $inicio;
        return $this;
    }

    /** Último dia de validade (AAAA-MM-DD, inclusivo; null: sem fim). */
    public function getFim() {
        return $this->fim;
    }

    /** Define o último dia de validade (AAAA-MM-DD, inclusivo; null: sem fim). */
    public function setFim($fim) {
        $this->fim = $fim;
        return $this;
    }

    /** Indica se a promoção está ligada (1) ou desligada (0). */
    public function getAtivo() {
        return $this->ativo;
    }

    /** Define se a promoção está ligada (1) ou desligada (0). */
    public function setAtivo($ativo) {
        $this->ativo = $ativo;
        return $this;
    }

    /** Posição da promoção na lista (menor primeiro). */
    public function getOrdem() {
        return $this->ordem;
    }

    /** Define a posição da promoção na lista (menor primeiro). */
    public function setOrdem($ordem) {
        $this->ordem = $ordem;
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

    /** Data e hora da última alteração do registro. */
    public function getAtualizadoEm() {
        return $this->atualizadoEm;
    }

    /** Define a data e hora da última alteração do registro. */
    public function setAtualizadoEm($atualizadoEm) {
        $this->atualizadoEm = $atualizadoEm;
        return $this;
    }

    /** Nome da categoria (só na lista do painel; não é coluna). */
    public function getCategoria() {
        return $this->categoria;
    }

    /** Define o nome da categoria (só na lista do painel; não é coluna). */
    public function setCategoria($categoria) {
        $this->categoria = $categoria;
        return $this;
    }

    /** Nome da segunda categoria do combo (só na lista do painel; não é coluna). */
    public function getCombo() {
        return $this->combo;
    }

    /** Define o nome da segunda categoria do combo (só na lista do painel; não é coluna). */
    public function setCombo($combo) {
        $this->combo = $combo;
        return $this;
    }

    /** Desconto que coube a esta promoção na última conta, em centavos. */
    public function getDescontoCentavos() {
        return $this->descontoCentavos;
    }

    /** Define o desconto que coube a esta promoção na última conta, em centavos. */
    public function setDescontoCentavos($descontoCentavos) {
        $this->descontoCentavos = (int) $descontoCentavos;
        return $this;
    }

    /** Promoção ligada (ativo = 1). */
    public function isAtivo() {
        return (int) $this->ativo === 1;
    }

    /** Promoção do tipo frete grátis (não desconta dos produtos). */
    public function isFreteGratis() {
        return (int) $this->tipo === self::TIPO_FRETE;
    }

    /** Confere se o tipo é uma das constantes TIPO_*. */
    public static function isTipoValido($tipo) {
        return is_int($tipo) && isset(self::TIPOS[$tipo]);
    }

    /** Texto do tipo da promoção (null se desconhecido). */
    public function getTipoDescricao() {
        if (isset(self::TIPOS[(int) $this->tipo])) {
            return self::TIPOS[(int) $this->tipo];
        }
        return null;
    }

    /** Compra mínima em centavos, convertida do valor em reais. */
    public function getMinimoCentavos() {
        return (int) Dinheiro::paraCentavos($this->minimo);
    }

    /** Percentual em centésimos de ponto percentual (10,5% = 1050); 0 sem percentual. */
    public function getPercentualCentesimos() {
        if ($this->percentual === null) {
            return 0;
        }
        return (int) Dinheiro::paraCentavos($this->percentual);
    }

    /**
     * Situação no dia (AAAA-MM-DD): inativa, agendada (antes do início), vencida (depois do fim) ou ativa, nesta ordem.
     */
    public function getSituacao($hoje) {
        if (!$this->isAtivo()) {
            return self::SITUACAO_INATIVA;
        }
        if ($this->inicio !== null && $hoje < $this->inicio) {
            return self::SITUACAO_AGENDADA;
        }
        if ($this->fim !== null && $hoje > $this->fim) {
            return self::SITUACAO_VENCIDA;
        }
        return self::SITUACAO_ATIVA;
    }

    /** A linha do carrinho é da categoria (sem categoria definida, vale qualquer linha). */
    private function isDaCategoria($linha, $idCategoria) {
        if ($idCategoria === null) {
            return true;
        }
        return $linha->getIdCategoria() !== null && (int) $linha->getIdCategoria() === (int) $idCategoria;
    }

    /** Alguma linha do carrinho é da categoria. */
    private function temCategoria($linhas, $idCategoria) {
        foreach ($linhas as $linha) {
            if ($linha->getIdCategoria() !== null && (int) $linha->getIdCategoria() === (int) $idCategoria) {
                return true;
            }
        }
        return false;
    }

    /**
     * Desconto da promoção em cada linha do carrinho (centavos, na ordem das linhas, nunca acima do subtotal da linha); frete grátis não desconta dos produtos.
     * Leve N pague M e percentual/combo (vale o menor preço entre a promoção e o promocional do produto) ficam em métodos próprios.
     */
    public function calcularLinhas($linhas) {
        $descontos = [];
        foreach ($linhas as $linha) {
            $descontos[] = 0;
        }
        $tipo = (int) $this->tipo;
        if ($tipo === self::TIPO_LEVE) {
            return $this->calcularLeve($linhas, $descontos);
        }
        if ($tipo === self::TIPO_PERCENTUAL) {
            return $this->calcularPercentual($linhas, $descontos, null);
        }
        if ($tipo === self::TIPO_COMBO && $this->temCategoria($linhas, $this->idCategoria) && $this->temCategoria($linhas, $this->idCombo)) {
            return $this->calcularPercentual($linhas, $descontos, $this->idCombo);
        }
        return $descontos;
    }

    /** Leve N pague M: soma aos descontos de cada linha as unidades mais baratas que saem grátis (centavos). */
    private function calcularLeve($linhas, $descontos) {
        $compre = (int) $this->compre;
        $pague = (int) $this->pague;
        if ($compre < 2 || $pague < 1 || $pague >= $compre) {
            return $descontos;
        }
        // Cada unidade vira preço * 100 + posição da linha (o carrinho tem no máximo 30 linhas): ordenar os inteiros ordena os preços.
        $unidades = [];
        foreach ($linhas as $indice => $linha) {
            if (!$this->isDaCategoria($linha, $this->idCategoria)) {
                continue;
            }
            for ($unidade = 0; $unidade < (int) $linha->getQuantidade(); $unidade++) {
                $unidades[] = (int) $linha->getPrecoCentavos() * 100 + $indice;
            }
        }
        sort($unidades);
        $gratis = intdiv(count($unidades), $compre) * ($compre - $pague);
        for ($posicao = 0; $posicao < $gratis; $posicao++) {
            $descontos[$unidades[$posicao] % 100] += intdiv($unidades[$posicao], 100);
        }
        return $descontos;
    }

    /** Percentual e combo: soma aos descontos de cada linha o que passar do preço promocional do produto (centavos). */
    private function calcularPercentual($linhas, $descontos, $idOutra) {
        $centesimos = $this->getPercentualCentesimos();
        foreach ($linhas as $indice => $linha) {
            if (!$this->isDaCategoria($linha, $this->idCategoria) && ($idOutra === null || !$this->isDaCategoria($linha, $idOutra))) {
                continue;
            }
            $normal = (int) $linha->getPrecoNormalCentavos();
            $unitario = $normal - Dinheiro::percentual($normal, $centesimos);
            $desconto = $linha->getSubtotalCentavos() - Dinheiro::multiplicar($unitario, $linha->getQuantidade());
            if ($desconto > 0) {
                $descontos[$indice] = $desconto;
            }
        }
        return $descontos;
    }

    /**
     * Descrição da regra em texto (lista do painel).
     */
    public function getRegra() {
        $tipo = (int) $this->tipo;
        $percentual = rtrim(rtrim(number_format($this->getPercentualCentesimos() / 100, 2, ",", ""), "0"), ",");
        if ($tipo === self::TIPO_LEVE) {
            $escopo = "em todos os produtos";
            if ($this->idCategoria !== null) {
                $escopo = "em " . $this->categoria;
            }
            return "Leve " . (int) $this->compre . " e pague " . (int) $this->pague . " " . $escopo;
        }
        if ($tipo === self::TIPO_PERCENTUAL) {
            return $percentual . "% em " . $this->categoria;
        }
        if ($tipo === self::TIPO_FRETE) {
            return "Frete grátis acima de " . Dinheiro::paraReais($this->getMinimoCentavos());
        }
        return $percentual . "% levando " . $this->categoria . " e " . $this->combo . " juntas";
    }

    /**
     * Recorte para a auditoria (mapa campo => valor): as regras da promoção.
     */
    public function getRecorteAuditoria() {
        return [
            "nome" => $this->nome,
            "tipo" => $this->getTipoDescricao(),
            "categoria" => $this->getInteiroOuNulo($this->idCategoria),
            "combo" => $this->getInteiroOuNulo($this->idCombo),
            "compre" => $this->getInteiroOuNulo($this->compre),
            "pague" => $this->getInteiroOuNulo($this->pague),
            "percentual" => $this->percentual,
            "minimo" => $this->minimo,
            "inicio" => $this->inicio,
            "fim" => $this->fim,
            "ordem" => (int) $this->ordem,
            "ativo" => $this->getSimNao($this->isAtivo())
        ];
    }

    /** Texto "Sim" ou "Não" para o recorte da auditoria. */
    private function getSimNao($valor) {
        if ($valor) {
            return "Sim";
        }
        return "Não";
    }

    /** Converte para inteiro, mantendo null. */
    private function getInteiroOuNulo($valor) {
        if ($valor === null) {
            return null;
        }
        return (int) $valor;
    }

    /**
     * Formato da API (painel): as regras, a descrição da regra e a situação de hoje.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $situacao = $this->getSituacao(DateUtils::currentDate());
        $percentual = null;
        if ($this->percentual !== null) {
            $percentual = Dinheiro::paraDecimal($this->getPercentualCentesimos());
        }
        return [
            "id" => (int) $this->id,
            "nome" => $this->nome,
            "tipo" => (int) $this->tipo,
            "tipoDescricao" => $this->getTipoDescricao(),
            "idCategoria" => $this->getInteiroOuNulo($this->idCategoria),
            "categoria" => $this->categoria,
            "idCombo" => $this->getInteiroOuNulo($this->idCombo),
            "combo" => $this->combo,
            "compre" => $this->getInteiroOuNulo($this->compre),
            "pague" => $this->getInteiroOuNulo($this->pague),
            "percentual" => $percentual,
            "minimo" => Dinheiro::paraDecimal($this->getMinimoCentavos()),
            "inicio" => $this->inicio,
            "fim" => $this->fim,
            "ativo" => $this->isAtivo(),
            "ordem" => (int) $this->ordem,
            "regra" => $this->getRegra(),
            "situacao" => $situacao,
            "situacaoDescricao" => self::SITUACOES[$situacao],
            "atualizadoEm" => $this->atualizadoEm
        ];
    }

}
