<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Funcionalidade opcional da loja que o Dono liga e desliga (F03). A lista é fixa (as chaves CHAVE_*); a tabela guarda só o
 * liga/desliga de cada uma (chave sem linha = ligada). O núcleo (catálogo, carrinho, checkout, pedidos, produtos, estoque,
 * usuários, auditoria e o arrependimento do CDC) não está na lista e nunca desliga. Nome, grupo, descrição e dependências
 * ficam em mapas por chave; a funcionalidade "efetiva" está ligada e com todas as dependências efetivas.
 * @author Walter Felipe Bachmann
 * @since 02/12/2026
 */
class ModelFuncionalidade implements JsonSerializable {

    const CHAVE_CATEGORIAS = "categorias";
    const CHAVE_HOME = "home";
    const CHAVE_FAVORITOS = "favoritos";
    const CHAVE_AVALIACOES = "avaliacoes";
    const CHAVE_PIX_MANUAL = "pix_manual";
    const CHAVE_PIX_AUTOMATICO = "pix_automatico";
    const CHAVE_CARTAO = "cartao";
    const CHAVE_MELHOR_ENVIO = "melhor_envio";
    const CHAVE_RETIRADA = "retirada";
    const CHAVE_ETIQUETA = "etiqueta";
    const CHAVE_ENDERECOS = "enderecos";
    const CHAVE_CUPONS = "cupons";
    const CHAVE_TROCAS = "trocas";
    const CHAVE_CLIENTES = "clientes";
    const CHAVE_PROMOCOES = "promocoes";
    const CHAVE_NEWSLETTER = "newsletter";
    const CHAVE_CAMPANHAS = "campanhas";
    const CHAVE_REPOSICAO = "reposicao";
    const CHAVE_ATENDIMENTO = "atendimento";
    const CHAVE_DUVIDAS = "duvidas";
    const CHAVE_PERGUNTAS = "perguntas";
    const CHAVE_RELATORIOS = "relatorios";
    const CHAVE_INCIDENTES = "incidentes";
    const CHAVE_PAGINAS = "paginas";
    const CHAVE_WHATSAPP = "whatsapp";
    const CHAVE_INSTAGRAM = "instagram";

    const GRUPO_CATALOGO = "Catálogo";
    const GRUPO_PAGAMENTO = "Pagamento";
    const GRUPO_ENTREGA = "Entrega";
    const GRUPO_VENDAS = "Vendas";
    const GRUPO_MARKETING = "Marketing";
    const GRUPO_ATENDIMENTO = "Atendimento";
    const GRUPO_GESTAO = "Gestão";
    const GRUPO_LOJA = "Loja";

    // A lista fixa, na ordem da tela: chave => nome. Só estas chaves existem (o roteador recusa outra).
    const NOMES = [
        self::CHAVE_CATEGORIAS => "Categorias",
        self::CHAVE_HOME => "Home configurável",
        self::CHAVE_FAVORITOS => "Favoritos",
        self::CHAVE_AVALIACOES => "Avaliações",
        self::CHAVE_PIX_MANUAL => "PIX manual",
        self::CHAVE_PIX_AUTOMATICO => "PIX automático",
        self::CHAVE_CARTAO => "Cartão",
        self::CHAVE_MELHOR_ENVIO => "Frete automático (Melhor Envio)",
        self::CHAVE_RETIRADA => "Retirada na loja",
        self::CHAVE_ETIQUETA => "Etiqueta e rastreio",
        self::CHAVE_ENDERECOS => "Endereços salvos",
        self::CHAVE_CUPONS => "Cupons",
        self::CHAVE_TROCAS => "Devolução e troca por item",
        self::CHAVE_CLIENTES => "Clientes no painel",
        self::CHAVE_PROMOCOES => "Promoções automáticas",
        self::CHAVE_NEWSLETTER => "Newsletter",
        self::CHAVE_CAMPANHAS => "Carrinho abandonado e campanhas",
        self::CHAVE_REPOSICAO => "Aviso de reposição",
        self::CHAVE_ATENDIMENTO => "Atendimento (chamados)",
        self::CHAVE_DUVIDAS => "Dúvidas do produto",
        self::CHAVE_PERGUNTAS => "Perguntas frequentes",
        self::CHAVE_RELATORIOS => "Relatórios",
        self::CHAVE_INCIDENTES => "Incidentes de segurança",
        self::CHAVE_PAGINAS => "Páginas institucionais",
        self::CHAVE_WHATSAPP => "WhatsApp",
        self::CHAVE_INSTAGRAM => "Instagram"
    ];

    const GRUPOS = [
        self::CHAVE_CATEGORIAS => self::GRUPO_CATALOGO,
        self::CHAVE_HOME => self::GRUPO_CATALOGO,
        self::CHAVE_FAVORITOS => self::GRUPO_CATALOGO,
        self::CHAVE_AVALIACOES => self::GRUPO_CATALOGO,
        self::CHAVE_PIX_MANUAL => self::GRUPO_PAGAMENTO,
        self::CHAVE_PIX_AUTOMATICO => self::GRUPO_PAGAMENTO,
        self::CHAVE_CARTAO => self::GRUPO_PAGAMENTO,
        self::CHAVE_MELHOR_ENVIO => self::GRUPO_ENTREGA,
        self::CHAVE_RETIRADA => self::GRUPO_ENTREGA,
        self::CHAVE_ETIQUETA => self::GRUPO_ENTREGA,
        self::CHAVE_ENDERECOS => self::GRUPO_VENDAS,
        self::CHAVE_CUPONS => self::GRUPO_VENDAS,
        self::CHAVE_TROCAS => self::GRUPO_VENDAS,
        self::CHAVE_CLIENTES => self::GRUPO_VENDAS,
        self::CHAVE_PROMOCOES => self::GRUPO_MARKETING,
        self::CHAVE_NEWSLETTER => self::GRUPO_MARKETING,
        self::CHAVE_CAMPANHAS => self::GRUPO_MARKETING,
        self::CHAVE_REPOSICAO => self::GRUPO_MARKETING,
        self::CHAVE_ATENDIMENTO => self::GRUPO_ATENDIMENTO,
        self::CHAVE_DUVIDAS => self::GRUPO_ATENDIMENTO,
        self::CHAVE_PERGUNTAS => self::GRUPO_ATENDIMENTO,
        self::CHAVE_RELATORIOS => self::GRUPO_GESTAO,
        self::CHAVE_INCIDENTES => self::GRUPO_GESTAO,
        self::CHAVE_PAGINAS => self::GRUPO_LOJA,
        self::CHAVE_WHATSAPP => self::GRUPO_LOJA,
        self::CHAVE_INSTAGRAM => self::GRUPO_LOJA
    ];

    const DESCRICOES = [
        self::CHAVE_CATEGORIAS => "Categoria do produto, filtro de categoria da vitrine e cadastro no painel.",
        self::CHAVE_HOME => "Seções de produtos acima da lista do catálogo (novidades, ofertas, mais vendidos, manual).",
        self::CHAVE_FAVORITOS => "Coração nos produtos e a lista de favoritos do cliente.",
        self::CHAVE_AVALIACOES => "Avaliações dos clientes na página do produto e a moderação no painel.",
        self::CHAVE_PIX_MANUAL => "PIX com a chave da loja e confirmação manual do pagamento.",
        self::CHAVE_PIX_AUTOMATICO => "PIX com QR Code e confirmação automática pelo Mercado Pago.",
        self::CHAVE_CARTAO => "Cartão de crédito ou débito pelo Mercado Pago e o parcelamento na página do produto.",
        self::CHAVE_MELHOR_ENVIO => "Cotação de frete pelo Melhor Envio no carrinho, no checkout e na página do produto.",
        self::CHAVE_RETIRADA => "Retirada do pedido na loja, sem frete.",
        self::CHAVE_ETIQUETA => "Compra da etiqueta e rastreamento automático pelo Melhor Envio.",
        self::CHAVE_ENDERECOS => "Endereços salvos na conta do cliente e a escolha deles no checkout.",
        self::CHAVE_CUPONS => "Cupons de desconto no carrinho e no checkout e o cadastro no painel.",
        self::CHAVE_TROCAS => "Solicitação de devolução ou troca por item, com fotos (o arrependimento do CDC continua).",
        self::CHAVE_CLIENTES => "Lista e detalhe dos clientes no painel.",
        self::CHAVE_PROMOCOES => "Promoções automáticas por período, categoria ou produto.",
        self::CHAVE_NEWSLETTER => "Inscrição na newsletter com confirmação por e-mail.",
        self::CHAVE_CAMPANHAS => "E-mails de carrinho abandonado e campanhas para os inscritos da newsletter.",
        self::CHAVE_REPOSICAO => "Aviso por e-mail quando um produto esgotado volta ao estoque.",
        self::CHAVE_ATENDIMENTO => "Chamados de atendimento entre o cliente e a loja.",
        self::CHAVE_DUVIDAS => "Perguntas dos clientes sobre o produto, respondidas pela loja.",
        self::CHAVE_PERGUNTAS => "Página de perguntas frequentes.",
        self::CHAVE_RELATORIOS => "Relatórios de vendas, estoque, financeiro, clientes e devoluções.",
        self::CHAVE_INCIDENTES => "Registro de incidentes de segurança (LGPD).",
        self::CHAVE_PAGINAS => "Termos, privacidade, trocas, entrega e contato.",
        self::CHAVE_WHATSAPP => "Botão do WhatsApp na loja e na página do produto.",
        self::CHAVE_INSTAGRAM => "Link do Instagram no rodapé e no contato."
    ];

    // Dependências: chave => chaves de que ela precisa. Desligar a dependência desliga a funcionalidade (efetiva), sem mudar a linha dela.
    const DEPENDENCIAS = [
        self::CHAVE_CAMPANHAS => [self::CHAVE_NEWSLETTER],
        self::CHAVE_ETIQUETA => [self::CHAVE_MELHOR_ENVIO],
        self::CHAVE_PERGUNTAS => [self::CHAVE_PAGINAS]
    ];

    // Partes de outra funcionalidade que somem quando esta desliga (a outra continua funcionando): chave => [afetada => parte].
    const PARTES = [
        self::CHAVE_CATEGORIAS => [self::CHAVE_RELATORIOS => "Quebra por categoria"]
    ];

    // Meio de pagamento (recebimento.tipo) e forma de entrega (transportadora.tipo) => funcionalidade que os liga.
    const PAGAMENTOS = [
        ModelRecebimento::TIPO_PIX_MANUAL => self::CHAVE_PIX_MANUAL,
        ModelRecebimento::TIPO_PIX_AUTOMATICO => self::CHAVE_PIX_AUTOMATICO,
        ModelRecebimento::TIPO_CARTAO => self::CHAVE_CARTAO
    ];
    const ENTREGAS = [
        ModelTransportadora::TIPO_MELHOR_ENVIO => self::CHAVE_MELHOR_ENVIO,
        ModelTransportadora::TIPO_RETIRADA => self::CHAVE_RETIRADA
    ];

    private $id;
    private $chave;
    private $ativo = 1;
    private $atualizadoEm;
    // Não é coluna: ligada e com as dependências ligadas (preenchida por quem monta a lista).
    private $efetiva = true;

    /** Retorna o id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Retorna a chave que identifica a funcionalidade. */
    public function getChave() {
        return $this->chave;
    }

    /** Define a chave que identifica a funcionalidade. */
    public function setChave($chave) {
        $this->chave = $chave;
        return $this;
    }

    /** Indica se está ligado (visível na loja). */
    public function getAtivo() {
        return $this->ativo;
    }

    /** Define se está ligado (visível na loja). */
    public function setAtivo($ativo) {
        $this->ativo = $ativo;
        return $this;
    }

    /** Indica se a funcionalidade está ligada (ativo = 1). */
    public function isAtivo() {
        return (int) $this->ativo === 1;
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

    /** Indica se a funcionalidade está efetivamente ligada. */
    public function isEfetiva() {
        return $this->efetiva;
    }

    /** Define se a funcionalidade está efetivamente ligada. */
    public function setEfetiva($efetiva) {
        $this->efetiva = $efetiva;
        return $this;
    }

    /** Confere se a chave é de uma funcionalidade conhecida. */
    public static function isChaveValida($chave) {
        return is_string($chave) && isset(self::NOMES[$chave]);
    }

    /**
     * Diz se a funcionalidade vale de fato com o mapa chave => ligada (sem linha = ligada): a própria e todas as dependências.
     */
    public static function isEfetivaNoMapa($chave, $mapa) {
        if (isset($mapa[$chave]) && !$mapa[$chave]) {
            return false;
        }
        if (isset(self::DEPENDENCIAS[$chave])) {
            foreach (self::DEPENDENCIAS[$chave] as $dependencia) {
                if (!self::isEfetivaNoMapa($dependencia, $mapa)) {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * Chaves efetivas com o mapa chave => ligada, na ordem da lista.
     */
    public static function getEfetivas($mapa) {
        $efetivas = [];
        foreach (array_keys(self::NOMES) as $chave) {
            if (self::isEfetivaNoMapa($chave, $mapa)) {
                $efetivas[] = $chave;
            }
        }
        return $efetivas;
    }

    /**
     * Chaves que dependem desta (direta ou indiretamente) e ficam desligadas junto com ela, na ordem da lista.
     */
    public static function getAfetadas($chave) {
        $afetadas = [];
        foreach (array_keys(self::NOMES) as $outra) {
            if ($outra !== $chave && self::isDependente($outra, $chave)) {
                $afetadas[] = $outra;
            }
        }
        return $afetadas;
    }

    /** Indica se a chave depende, direta ou indiretamente, da dependência informada. */
    private static function isDependente($chave, $dependencia) {
        if (!isset(self::DEPENDENCIAS[$chave])) {
            return false;
        }
        foreach (self::DEPENDENCIAS[$chave] as $direta) {
            if ($direta === $dependencia || self::isDependente($direta, $dependencia)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Textos das partes de outras funcionalidades que somem com esta ("Relatórios: quebra por categoria").
     */
    public static function getPartes($chave) {
        $partes = [];
        if (isset(self::PARTES[$chave])) {
            foreach (self::PARTES[$chave] as $afetada => $parte) {
                $partes[] = self::NOMES[$afetada] . ": " . mb_strtolower($parte, "UTF-8");
            }
        }
        return $partes;
    }

    /**
     * Funcionalidade que liga o meio de pagamento do tipo (recebimento.tipo), ou null se não há.
     */
    public static function getChavePagamento($tipo) {
        if (isset(self::PAGAMENTOS[(int) $tipo])) {
            return self::PAGAMENTOS[(int) $tipo];
        }
        return null;
    }

    /**
     * Funcionalidade que liga a forma de entrega do tipo (transportadora.tipo), ou null se não há.
     */
    public static function getChaveEntrega($tipo) {
        if (isset(self::ENTREGAS[(int) $tipo])) {
            return self::ENTREGAS[(int) $tipo];
        }
        return null;
    }

    /**
     * Recorte para a auditoria (mapa campo => valor): a chave e se está ligada.
     */
    public function getRecorteAuditoria() {
        $ativo = "não";
        if ($this->isAtivo()) {
            $ativo = "sim";
        }
        return ["funcionalidade" => $this->chave, "ativo" => $ativo];
    }

    /**
     * Formato do painel: a linha (ativo) e o efeito real (efetiva), com o que ela exige (dependeDe), o que desliga junto (afeta) e as
     * partes de outras que somem (partes).
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        $dependeDe = [];
        if (isset(self::DEPENDENCIAS[$this->chave])) {
            $dependeDe = self::DEPENDENCIAS[$this->chave];
        }
        return [
            "chave" => $this->chave,
            "nome" => self::NOMES[$this->chave],
            "descricao" => self::DESCRICOES[$this->chave],
            "grupo" => self::GRUPOS[$this->chave],
            "ativo" => $this->isAtivo(),
            "efetiva" => $this->efetiva,
            "dependeDe" => $dependeDe,
            "afeta" => self::getAfetadas($this->chave),
            "partes" => self::getPartes($this->chave),
            "atualizadoEm" => $this->atualizadoEm
        ];
    }

}
