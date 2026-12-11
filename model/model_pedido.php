<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;
use Utils\DateUtils;
use Utils\Dinheiro;

/**
 * Pedido do cliente: fotografia do comprador, do endereço, do frete, do meio de pagamento (com a conta PIX) e dos valores na
 * hora da compra (nada é relido do cadastro depois). Os valores ficam como o decimal do banco ("123.45"); as contas usam os
 * getters em centavos. pagamento é o tipo do meio escolhido (ModelRecebimento::TIPO_*).
 * Três situações independentes (pedido, pagamento e envio) que só mudam por transição condicional (getAcoes diz o que vale
 * em cada estado); envio null = ainda sem envio (antes do pagamento). itens e devolucao são relacionamentos (não são colunas).
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ModelPedido implements JsonSerializable {

    const SITUACAO_AGUARDANDO = 1;
    const SITUACAO_PAGO = 2;
    const SITUACAO_CANCELADO = 3;
    const SITUACAO_EXPIRADO = 4;
    const SITUACAO_REVISAO = 5;
    const SITUACAO_CONCLUIDO = 6;
    const SITUACOES = [
        self::SITUACAO_AGUARDANDO => "Aguardando pagamento",
        self::SITUACAO_PAGO => "Pago",
        self::SITUACAO_CANCELADO => "Cancelado",
        self::SITUACAO_EXPIRADO => "Expirado",
        self::SITUACAO_REVISAO => "Em revisão",
        self::SITUACAO_CONCLUIDO => "Concluído"
    ];
    const PAGAMENTO_PENDENTE = 1;
    const PAGAMENTO_APROVADO = 2;
    const PAGAMENTO_ESTORNO_PENDENTE = 3;
    const PAGAMENTO_ESTORNADO = 4;
    const PAGAMENTOS = [
        self::PAGAMENTO_PENDENTE => "Pagamento pendente",
        self::PAGAMENTO_APROVADO => "Pagamento aprovado",
        self::PAGAMENTO_ESTORNO_PENDENTE => "Estorno pendente",
        self::PAGAMENTO_ESTORNADO => "Estornado"
    ];
    const ENVIO_AGUARDANDO = 1;
    const ENVIO_SEPARANDO = 2;
    const ENVIO_POSTADO = 3;
    const ENVIO_ENTREGUE = 4;
    const ENVIO_DEVOLUCAO = 5;
    const ENVIOS = [
        self::ENVIO_AGUARDANDO => "Aguardando envio",
        self::ENVIO_SEPARANDO => "Separando",
        self::ENVIO_POSTADO => "Postado",
        self::ENVIO_ENTREGUE => "Entregue",
        self::ENVIO_DEVOLUCAO => "Devolução"
    ];
    // Na retirada, postar é deixar pronto e entregar é o cliente retirar.
    const ENVIOS_RETIRADA = [
        self::ENVIO_POSTADO => "Pronto para retirada",
        self::ENVIO_ENTREGUE => "Retirado"
    ];
    // Ações do painel (rotas POST /api/pedidos/painel/<acao>), na ordem dos botões.
    const ACAO_CONFIRMAR = "confirmar";
    const ACAO_LIBERAR = "liberar";
    const ACAO_SEPARAR = "separar";
    const ACAO_POSTAR = "postar";
    const ACAO_ENTREGAR = "entregar";
    const ACAO_NOTA = "nota";
    const ACAO_CANCELAR = "cancelar";
    const ACAO_DEVOLUCAO = "devolucao";
    const ACAO_ESTORNAR = "estornar";
    // Ações da devolução por arrependimento (E15; só existem com a devolução carregada).
    const ACAO_RECEBER_DEVOLUCAO = "receber-devolucao";
    const ACAO_AVALIAR_DEVOLUCAO = "avaliar-devolucao";
    const ACAO_RECUSAR_DEVOLUCAO = "recusar-devolucao";
    // E45: reembolso parcial dos itens aceitos da devolução e criação do pedido de troca.
    const ACAO_ESTORNAR_DEVOLUCAO = "estornar-devolucao";
    const ACAO_TROCAR_DEVOLUCAO = "trocar-devolucao";
    const TAMANHO_RASTREIO = 40;
    const TAMANHO_CHAVE_NOTA = 44;
    // Padrão do prazo de pagamento (e da reserva) por tipo, quando o meio não informa: 2 h no PIX manual, 30 min no automático (o mínimo do PIX no Mercado Pago).
    const MINUTOS_RESERVA = 120;
    const MINUTOS_RESERVA_PIX_AUTOMATICO = 30;
    // Alerta do painel: pago com o envio ainda aguardando ou separando há mais de 2 dias úteis (segunda a sexta, sem feriados).
    const DIAS_UTEIS_PARADO = 2;
    const UFS = ["AC", "AL", "AP", "AM", "BA", "CE", "DF", "ES", "GO", "MA", "MT", "MS", "MG", "PA", "PB", "PR", "PE", "PI",
        "RJ", "RN", "RS", "RO", "RR", "SC", "SP", "SE", "TO"];
    const TAMANHO_NOME = 100;
    const TAMANHO_EMAIL = 150;
    const TAMANHO_LOGRADOURO = 150;
    const TAMANHO_NUMERO = 20;
    const TAMANHO_COMPLEMENTO = 100;
    const TAMANHO_BAIRRO = 100;
    const TAMANHO_CIDADE = 100;
    const TAMANHO_FRETE = 40;

    private $id;
    private $idUsuario;
    // Pedido de troca (E45): o id do pedido original; null nos demais.
    private $idOriginal;
    private $situacao = self::SITUACAO_AGUARDANDO;
    private $pagamentoSituacao = self::PAGAMENTO_PENDENTE;
    private $envioSituacao;
    private $pagamento = ModelRecebimento::TIPO_PIX_MANUAL;
    private $idRecebimento;
    private $recebimento;
    private $instrucoes;
    private $pixTitular;
    private $pixTipo;
    private $pixChave;
    private $pixBanco;
    private $chave;
    private $nome;
    private $email;
    private $telefone;
    private $cpf;
    private $cep;
    private $logradouro;
    private $numero;
    private $complemento;
    private $bairro;
    private $cidade;
    private $uf;
    private $idTransportadora;
    private $transportadora;
    private $servico;
    private $prazo = 0;
    private $retirada = 0;
    private $localRetirada;
    private $subtotalBruto = "0.00";
    private $desconto = "0.00";
    private $descontoPagamento = "0.00";
    // Cupom (E52, fotografia): código, desconto nos produtos e se zerou o frete (frete grátis).
    private $cupom;
    private $cupomDesconto = "0.00";
    private $cupomFrete = 0;
    // Promoções automáticas (E53, fotografia): desconto nos produtos, nomes aplicados e se zeraram o frete (frete grátis).
    private $promocaoDesconto = "0.00";
    private $promocaoNome;
    private $promocaoFrete = 0;
    private $frete = "0.00";
    private $total = "0.00";
    private $expiraEm;
    private $rastreio;
    private $notaNumero;
    private $notaChave;
    private $pagoEm;
    private $postadoEm;
    private $entregueEm;
    private $canceladoEm;
    private $termosVersao;
    private $privacidadeVersao;
    private $criadoEm;
    private $atualizadoEm;

    // Relacionamentos: não são colunas, a persistência não grava. historico e notificacoes só vêm no detalhe do painel (null:
    // não carregados, e então não saem no JSON); comAcoes põe as ações permitidas no JSON (só painel). resumido é o formato
    // enxuto da lista do painel.
    private $itens = [];
    private $historico = null;
    private $notificacoes = null;
    private $comAcoes = false;
    private $resumido = false;
    // Devolução por arrependimento: null com devolucaoCarregada é "o pedido não tem"; sem carregar, não sai no JSON.
    private $devolucao = null;
    private $devolucaoCarregada = false;
    // Não é coluna (F03): com a funcionalidade "trocas" desligada o pedido não oferece a solicitação por item; o arrependimento segue.
    private $solicitacaoLigada = true;
    // Não é coluna (F03): com "etiqueta" desligada o painel não oferece "Gerar etiqueta" (imprimir, cancelar e rastrear as existentes seguem).
    private $etiquetaLigada = true;
    // Não são colunas: minutos para pagar e desconto (centésimos de %) do meio de pagamento aplicado, só na criação do pedido.
    private $minutosPagamento = null;
    private $descontoPagamentoCentesimos = 0;
    // Não são colunas (E52): o cupom conferido para a criação (ModelCupom) e o frete que o frete grátis dispensou (centavos).
    private $cupomAplicado = null;
    // Não é coluna (E53): o resultado das promoções automáticas (ModelDesconto) conferido para a criação.
    private $descontoAplicado = null;
    private $freteDispensado = 0;
    // Cobrança do Mercado Pago (ModelPagamento): no detalhe do painel (e nas ações, para o estorno da E26); null não sai no JSON.
    private $cobranca = null;
    // Etiqueta do Melhor Envio (E29, ModelEntrega com os eventos de rastreio): null com entregaCarregada é "não tem"; sem carregar,
    // não sai no JSON.
    private $entrega = null;
    private $entregaCarregada = false;

    /** Id do pedido. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do pedido. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Id do cliente dono do pedido. */
    public function getIdUsuario() {
        return $this->idUsuario;
    }

    /** Define o id do cliente dono do pedido. */
    public function setIdUsuario($idUsuario) {
        $this->idUsuario = $idUsuario;
        return $this;
    }

    /** Id do pedido original, só no pedido de troca (null nos demais). */
    public function getIdOriginal() {
        return $this->idOriginal;
    }

    /** Define o id do pedido original, só no pedido de troca (null nos demais). */
    public function setIdOriginal($idOriginal) {
        $this->idOriginal = $idOriginal;
        return $this;
    }

    /** Pedido de troca (E45): aponta para o pedido original. */
    public function isTroca() {
        return $this->idOriginal !== null;
    }

    /** Situação do pedido (SITUACAO_*). */
    public function getSituacao() {
        return $this->situacao;
    }

    /** Define a situação do pedido (SITUACAO_*). */
    public function setSituacao($situacao) {
        $this->situacao = $situacao;
        return $this;
    }

    /** Situação do pagamento (PAGAMENTO_*). */
    public function getPagamentoSituacao() {
        return $this->pagamentoSituacao;
    }

    /** Define a situação do pagamento (PAGAMENTO_*). */
    public function setPagamentoSituacao($pagamentoSituacao) {
        $this->pagamentoSituacao = $pagamentoSituacao;
        return $this;
    }

    /** Situação do envio (ENVIO_*; null antes do pagamento). */
    public function getEnvioSituacao() {
        return $this->envioSituacao;
    }

    /** Define a situação do envio (ENVIO_*; null antes do pagamento). */
    public function setEnvioSituacao($envioSituacao) {
        $this->envioSituacao = $envioSituacao;
        return $this;
    }

    /** Tipo do meio de pagamento (o mesmo de recebimento.tipo). */
    public function getPagamento() {
        return $this->pagamento;
    }

    /** Define o tipo do meio de pagamento (o mesmo de recebimento.tipo). */
    public function setPagamento($pagamento) {
        $this->pagamento = $pagamento;
        return $this;
    }

    /** Id do meio de pagamento usado (null se o meio foi excluído). */
    public function getIdRecebimento() {
        return $this->idRecebimento;
    }

    /** Define o id do meio de pagamento usado (null se o meio foi excluído). */
    public function setIdRecebimento($idRecebimento) {
        $this->idRecebimento = $idRecebimento;
        return $this;
    }

    /** Nome do meio de pagamento (fotografia da compra). */
    public function getRecebimento() {
        return $this->recebimento;
    }

    /** Define o nome do meio de pagamento (fotografia da compra). */
    public function setRecebimento($recebimento) {
        $this->recebimento = $recebimento;
        return $this;
    }

    /** Instruções de pagamento do meio (fotografia da compra). */
    public function getInstrucoes() {
        return $this->instrucoes;
    }

    /** Define as instruções de pagamento do meio (fotografia da compra). */
    public function setInstrucoes($instrucoes) {
        $this->instrucoes = $instrucoes;
        return $this;
    }

    /** Titular da conta PIX (fotografia da compra). */
    public function getPixTitular() {
        return $this->pixTitular;
    }

    /** Define o titular da conta PIX (fotografia da compra). */
    public function setPixTitular($pixTitular) {
        $this->pixTitular = $pixTitular;
        return $this;
    }

    /** Tipo da chave PIX (fotografia da compra). */
    public function getPixTipo() {
        return $this->pixTipo;
    }

    /** Define o tipo da chave PIX (fotografia da compra). */
    public function setPixTipo($pixTipo) {
        $this->pixTipo = $pixTipo;
        return $this;
    }

    /** Chave PIX da conta (fotografia da compra). */
    public function getPixChave() {
        return $this->pixChave;
    }

    /** Define a chave PIX da conta (fotografia da compra). */
    public function setPixChave($pixChave) {
        $this->pixChave = $pixChave;
        return $this;
    }

    /** Banco da conta PIX (fotografia da compra). */
    public function getPixBanco() {
        return $this->pixBanco;
    }

    /** Define o banco da conta PIX (fotografia da compra). */
    public function setPixBanco($pixBanco) {
        $this->pixBanco = $pixBanco;
        return $this;
    }

    /** Chave de idempotência do pedido (UUID da tentativa de checkout). */
    public function getChave() {
        return $this->chave;
    }

    /** Define a chave de idempotência do pedido (UUID da tentativa de checkout). */
    public function setChave($chave) {
        $this->chave = $chave;
        return $this;
    }

    /** Nome do comprador. */
    public function getNome() {
        return $this->nome;
    }

    /** Define o nome do comprador. */
    public function setNome($nome) {
        $this->nome = $nome;
        return $this;
    }

    /** E-mail do comprador. */
    public function getEmail() {
        return $this->email;
    }

    /** Define o e-mail do comprador. */
    public function setEmail($email) {
        $this->email = $email;
        return $this;
    }

    /** Telefone do comprador (DDD e número, só dígitos). */
    public function getTelefone() {
        return $this->telefone;
    }

    /** Define o telefone do comprador (DDD e número, só dígitos). */
    public function setTelefone($telefone) {
        $this->telefone = $telefone;
        return $this;
    }

    /** Versão dos termos de uso aceita na compra. */
    public function getTermosVersao() {
        return $this->termosVersao;
    }

    /** Define a versão dos termos de uso aceita na compra. */
    public function setTermosVersao($termosVersao) {
        $this->termosVersao = $termosVersao;
        return $this;
    }

    /** Versão da política de privacidade aceita na compra. */
    public function getPrivacidadeVersao() {
        return $this->privacidadeVersao;
    }

    /** Define a versão da política de privacidade aceita na compra. */
    public function setPrivacidadeVersao($privacidadeVersao) {
        $this->privacidadeVersao = $privacidadeVersao;
        return $this;
    }

    /** CPF do comprador (só dígitos; sai mascarado no JSON). */
    public function getCpf() {
        return $this->cpf;
    }

    /** Define o CPF do comprador (só dígitos; sai mascarado no JSON). */
    public function setCpf($cpf) {
        $this->cpf = $cpf;
        return $this;
    }

    /** CEP de entrega (8 dígitos; null na retirada). */
    public function getCep() {
        return $this->cep;
    }

    /** Define o CEP de entrega (8 dígitos; null na retirada). */
    public function setCep($cep) {
        $this->cep = $cep;
        return $this;
    }

    /** Logradouro do endereço de entrega. */
    public function getLogradouro() {
        return $this->logradouro;
    }

    /** Define o logradouro do endereço de entrega. */
    public function setLogradouro($logradouro) {
        $this->logradouro = $logradouro;
        return $this;
    }

    /** Número do endereço de entrega. */
    public function getNumero() {
        return $this->numero;
    }

    /** Define o número do endereço de entrega. */
    public function setNumero($numero) {
        $this->numero = $numero;
        return $this;
    }

    /** Complemento do endereço de entrega. */
    public function getComplemento() {
        return $this->complemento;
    }

    /** Define o complemento do endereço de entrega. */
    public function setComplemento($complemento) {
        $this->complemento = $complemento;
        return $this;
    }

    /** Bairro do endereço de entrega. */
    public function getBairro() {
        return $this->bairro;
    }

    /** Define o bairro do endereço de entrega. */
    public function setBairro($bairro) {
        $this->bairro = $bairro;
        return $this;
    }

    /** Cidade do endereço de entrega. */
    public function getCidade() {
        return $this->cidade;
    }

    /** Define a cidade do endereço de entrega. */
    public function setCidade($cidade) {
        $this->cidade = $cidade;
        return $this;
    }

    /** UF do endereço de entrega. */
    public function getUf() {
        return $this->uf;
    }

    /** Define a UF do endereço de entrega. */
    public function setUf($uf) {
        $this->uf = $uf;
        return $this;
    }

    /** Id da transportadora escolhida (null se ela foi excluída). */
    public function getIdTransportadora() {
        return $this->idTransportadora;
    }

    /** Define o id da transportadora escolhida (null se ela foi excluída). */
    public function setIdTransportadora($idTransportadora) {
        $this->idTransportadora = $idTransportadora;
        return $this;
    }

    /** Nome da transportadora (fotografia da compra). */
    public function getTransportadora() {
        return $this->transportadora;
    }

    /** Define o nome da transportadora (fotografia da compra). */
    public function setTransportadora($transportadora) {
        $this->transportadora = $transportadora;
        return $this;
    }

    /** Serviço de entrega escolhido (fotografia da compra). */
    public function getServico() {
        return $this->servico;
    }

    /** Define o serviço de entrega escolhido (fotografia da compra). */
    public function setServico($servico) {
        $this->servico = $servico;
        return $this;
    }

    /** Prazo de entrega, em dias úteis. */
    public function getPrazo() {
        return $this->prazo;
    }

    /** Define o prazo de entrega, em dias úteis. */
    public function setPrazo($prazo) {
        $this->prazo = $prazo;
        return $this;
    }

    /** Indica se o pedido é para retirar na loja (1) ou entregar no endereço (0). */
    public function getRetirada() {
        return $this->retirada;
    }

    /** Define se o pedido é para retirar na loja (1) ou entregar no endereço (0). */
    public function setRetirada($retirada) {
        $this->retirada = $retirada;
        return $this;
    }

    /** Endereço e o horário da retirada (fotografia da compra). */
    public function getLocalRetirada() {
        return $this->localRetirada;
    }

    /** Define o endereço e o horário da retirada (fotografia da compra). */
    public function setLocalRetirada($localRetirada) {
        $this->localRetirada = $localRetirada;
        return $this;
    }

    /** Soma dos preços normais dos itens, em reais. */
    public function getSubtotalBruto() {
        return $this->subtotalBruto;
    }

    /** Define a soma dos preços normais dos itens, em reais. */
    public function setSubtotalBruto($subtotalBruto) {
        $this->subtotalBruto = $subtotalBruto;
        return $this;
    }

    /** Desconto dos itens (preço normal menos o cobrado), em reais. */
    public function getDesconto() {
        return $this->desconto;
    }

    /** Define o desconto dos itens (preço normal menos o cobrado), em reais. */
    public function setDesconto($desconto) {
        $this->desconto = $desconto;
        return $this;
    }

    /** Desconto do meio de pagamento, em reais. */
    public function getDescontoPagamento() {
        return $this->descontoPagamento;
    }

    /** Define o desconto do meio de pagamento, em reais. */
    public function setDescontoPagamento($descontoPagamento) {
        $this->descontoPagamento = $descontoPagamento;
        return $this;
    }

    /** Código do cupom aplicado (null sem cupom). */
    public function getCupom() {
        return $this->cupom;
    }

    /** Define o código do cupom aplicado (null sem cupom). */
    public function setCupom($cupom) {
        $this->cupom = $cupom;
        return $this;
    }

    /** Desconto do cupom nos produtos, em reais. */
    public function getCupomDesconto() {
        return $this->cupomDesconto;
    }

    /** Define o desconto do cupom nos produtos, em reais. */
    public function setCupomDesconto($cupomDesconto) {
        $this->cupomDesconto = $cupomDesconto;
        return $this;
    }

    /** Indica se o cupom zerou o frete (1) ou não (0). */
    public function getCupomFrete() {
        return $this->cupomFrete;
    }

    /** Define se o cupom zerou o frete (1) ou não (0). */
    public function setCupomFrete($cupomFrete) {
        $this->cupomFrete = $cupomFrete;
        return $this;
    }

    /** O cupom zerou o frete (frete grátis). */
    public function isCupomFrete() {
        return (int) $this->cupomFrete === 1;
    }

    /** Desconto das promoções automáticas nos produtos, em reais. */
    public function getPromocaoDesconto() {
        return $this->promocaoDesconto;
    }

    /** Define o desconto das promoções automáticas nos produtos, em reais. */
    public function setPromocaoDesconto($promocaoDesconto) {
        $this->promocaoDesconto = $promocaoDesconto;
        return $this;
    }

    /** Nomes das promoções automáticas aplicadas. */
    public function getPromocaoNome() {
        return $this->promocaoNome;
    }

    /** Define os nomes das promoções automáticas aplicadas. */
    public function setPromocaoNome($promocaoNome) {
        $this->promocaoNome = $promocaoNome;
        return $this;
    }

    /** Indica se uma promoção automática zerou o frete (1) ou não (0). */
    public function getPromocaoFrete() {
        return $this->promocaoFrete;
    }

    /** Define se uma promoção automática zerou o frete (1) ou não (0). */
    public function setPromocaoFrete($promocaoFrete) {
        $this->promocaoFrete = $promocaoFrete;
        return $this;
    }

    /** Uma promoção automática zerou o frete (frete grátis). */
    public function isPromocaoFrete() {
        return (int) $this->promocaoFrete === 1;
    }

    /**
     * Promoções automáticas (ModelDesconto) calculadas sobre o carrinho para a criação do pedido (E53); calcularTotais grava o
     * desconto, os nomes e o frete grátis. null tira as promoções.
     */
    public function aplicarPromocoes($desconto) {
        $this->descontoAplicado = $desconto;
        return $this;
    }

    /**
     * Cupom conferido para a criação do pedido (E52); calcularTotais aplica o desconto dele. null tira o cupom.
     */
    public function aplicarCupom($cupom) {
        $this->cupomAplicado = $cupom;
        return $this;
    }

    /**
     * Benefício do cupom na compra, em centavos (vai para o resgate): o desconto nos produtos mais o frete dispensado.
     */
    public function getBeneficioCupomCentavos() {
        return (int) Dinheiro::paraCentavos($this->cupomDesconto) + $this->freteDispensado;
    }

    /** Valor do frete, em reais. */
    public function getFrete() {
        return $this->frete;
    }

    /** Define o valor do frete, em reais. */
    public function setFrete($frete) {
        $this->frete = $frete;
        return $this;
    }

    /** Total do pedido, em reais. */
    public function getTotal() {
        return $this->total;
    }

    /** Define o total do pedido, em reais. */
    public function setTotal($total) {
        $this->total = $total;
        return $this;
    }

    /** Prazo para pagar (data e hora). */
    public function getExpiraEm() {
        return $this->expiraEm;
    }

    /** Define o prazo para pagar (data e hora). */
    public function setExpiraEm($expiraEm) {
        $this->expiraEm = $expiraEm;
        return $this;
    }

    /** Código de rastreio da postagem. */
    public function getRastreio() {
        return $this->rastreio;
    }

    /** Define o código de rastreio da postagem. */
    public function setRastreio($rastreio) {
        $this->rastreio = $rastreio;
        return $this;
    }

    /** Número da nota fiscal. */
    public function getNotaNumero() {
        return $this->notaNumero;
    }

    /** Define o número da nota fiscal. */
    public function setNotaNumero($notaNumero) {
        $this->notaNumero = $notaNumero;
        return $this;
    }

    /** Chave de acesso da nota fiscal (44 dígitos). */
    public function getNotaChave() {
        return $this->notaChave;
    }

    /** Define a chave de acesso da nota fiscal (44 dígitos). */
    public function setNotaChave($notaChave) {
        $this->notaChave = $notaChave;
        return $this;
    }

    /** Data e hora do pagamento. */
    public function getPagoEm() {
        return $this->pagoEm;
    }

    /** Define a data e hora do pagamento. */
    public function setPagoEm($pagoEm) {
        $this->pagoEm = $pagoEm;
        return $this;
    }

    /** Data e hora da postagem. */
    public function getPostadoEm() {
        return $this->postadoEm;
    }

    /** Define a data e hora da postagem. */
    public function setPostadoEm($postadoEm) {
        $this->postadoEm = $postadoEm;
        return $this;
    }

    /** Data e hora da entrega. */
    public function getEntregueEm() {
        return $this->entregueEm;
    }

    /** Define a data e hora da entrega. */
    public function setEntregueEm($entregueEm) {
        $this->entregueEm = $entregueEm;
        return $this;
    }

    /** Data e hora do cancelamento. */
    public function getCanceladoEm() {
        return $this->canceladoEm;
    }

    /** Define a data e hora do cancelamento. */
    public function setCanceladoEm($canceladoEm) {
        $this->canceladoEm = $canceladoEm;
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

    /** Itens do pedido (fotografia dos produtos na compra). */
    public function getItens() {
        return $this->itens;
    }

    /** Define os itens do pedido (fotografia dos produtos na compra). */
    public function setItens($itens) {
        $this->itens = $itens;
        return $this;
    }

    /** Linha do tempo do pedido (só no detalhe do painel). */
    public function getHistorico() {
        return $this->historico;
    }

    /** Define a linha do tempo do pedido (só no detalhe do painel). */
    public function setHistorico($historico) {
        $this->historico = $historico;
        return $this;
    }

    /** E-mails do pedido (só no detalhe do painel). */
    public function getNotificacoes() {
        return $this->notificacoes;
    }

    /** Define os e-mails do pedido (só no detalhe do painel). */
    public function setNotificacoes($notificacoes) {
        $this->notificacoes = $notificacoes;
        return $this;
    }

    /** Indica se o JSON leva as ações permitidas (só painel). */
    public function isComAcoes() {
        return $this->comAcoes;
    }

    /** Define se o JSON leva as ações permitidas (só painel). */
    public function setComAcoes($comAcoes) {
        $this->comAcoes = $comAcoes;
        return $this;
    }

    /** Indica se o JSON sai no formato enxuto da lista do painel. */
    public function isResumido() {
        return $this->resumido;
    }

    /** Define se o JSON sai no formato enxuto da lista do painel. */
    public function setResumido($resumido) {
        $this->resumido = $resumido;
        return $this;
    }

    /** Devolução do pedido (null: o pedido não tem). */
    public function getDevolucao() {
        return $this->devolucao;
    }

    /** Define a devolução do pedido e marca que ela foi carregada (null: o pedido não tem). */
    public function setDevolucao($devolucao) {
        $this->devolucao = $devolucao;
        $this->devolucaoCarregada = true;
        return $this;
    }

    /** Liga ou desliga a oferta de "Gerar etiqueta" no painel (funcionalidade "etiqueta"; não é coluna). */
    public function setEtiquetaLigada($etiquetaLigada) {
        $this->etiquetaLigada = $etiquetaLigada;
        return $this;
    }

    /** Liga ou desliga a solicitação de devolução ou troca por item (funcionalidade "trocas"; não é coluna). */
    public function setSolicitacaoLigada($solicitacaoLigada) {
        $this->solicitacaoLigada = $solicitacaoLigada;
        return $this;
    }

    /** Cobrança do Mercado Pago (só no detalhe do painel). */
    public function getCobranca() {
        return $this->cobranca;
    }

    /** Define a cobrança do Mercado Pago (só no detalhe do painel). */
    public function setCobranca($cobranca) {
        $this->cobranca = $cobranca;
        return $this;
    }

    /** Etiqueta e o rastreio do Melhor Envio (null: o pedido não tem). */
    public function getEntrega() {
        return $this->entrega;
    }

    /** Define a etiqueta e o rastreio e marca que foram carregados (null: o pedido não tem). */
    public function setEntrega($entrega) {
        $this->entrega = $entrega;
        $this->entregaCarregada = true;
        return $this;
    }

    /** Entrega por retirada na loja (sem frete nem endereço). */
    public function isRetirada() {
        return (int) $this->retirada === 1;
    }

    /** Pedido aguardando o pagamento (situação gravada, sem olhar o prazo). */
    public function isAguardando() {
        return (int) $this->situacao === self::SITUACAO_AGUARDANDO;
    }

    /**
     * Aguardando pagamento com o prazo da reserva vencido: para o cliente já é "Expirado" (sem tarefa agendada; a E13 grava).
     */
    public function isExpirado() {
        return $this->isAguardando() && is_string($this->expiraEm) && $this->expiraEm <= DateUtils::currentDateTime();
    }

    /**
     * Situação para exibir: a gravada, ou expirado quando o prazo do pagamento passou.
     */
    public function getSituacaoAtual() {
        if ($this->isExpirado()) {
            return self::SITUACAO_EXPIRADO;
        }
        return (int) $this->situacao;
    }

    /**
     * O prazo do pagamento passou: expirado gravado ou aguardando com expira_em vencido (o pagamento chega atrasado).
     */
    public function isPrazoVencido() {
        return (int) $this->situacao === self::SITUACAO_EXPIRADO || $this->isExpirado();
    }

    /** O envio está em uma das situações informadas (falso antes do pagamento). */
    private function isEnvio($envios) {
        return $this->envioSituacao !== null && in_array((int) $this->envioSituacao, $envios, true);
    }

    /** O pagamento está na situação informada. */
    private function isPagamento($pagamento) {
        return (int) $this->pagamentoSituacao === $pagamento;
    }

    /** O pedido está em uma das situações gravadas informadas. */
    private function isSituacao($situacoes) {
        return in_array((int) $this->situacao, $situacoes, true);
    }

    /**
     * Ações do painel permitidas no estado atual (a máquina de estados do pedido, documentada no CLAUDE.md). O servidor só
     * executa a ação que estiver nesta lista, conferida com o pedido travado.
     */
    public function getAcoes() {
        $acoes = [];
        $pago = $this->isSituacao([self::SITUACAO_PAGO]);
        if ($this->isSituacao([self::SITUACAO_AGUARDANDO, self::SITUACAO_EXPIRADO]) && $this->isPagamento(self::PAGAMENTO_PENDENTE)) {
            $acoes[] = self::ACAO_CONFIRMAR;
        }
        if ($this->isSituacao([self::SITUACAO_REVISAO]) && $this->isPagamento(self::PAGAMENTO_APROVADO)) {
            $acoes[] = self::ACAO_LIBERAR;
        }
        if ($pago && $this->isEnvio([self::ENVIO_AGUARDANDO])) {
            $acoes[] = self::ACAO_SEPARAR;
        }
        if ($pago && $this->isEnvio([self::ENVIO_AGUARDANDO, self::ENVIO_SEPARANDO])) {
            $acoes[] = self::ACAO_POSTAR;
        }
        if ($pago && $this->isEnvio([self::ENVIO_POSTADO])) {
            $acoes[] = self::ACAO_ENTREGAR;
        }
        if ($this->isSituacao([self::SITUACAO_PAGO, self::SITUACAO_CONCLUIDO])) {
            $acoes[] = self::ACAO_NOTA;
        }
        if ($this->isCancelavel()) {
            $acoes[] = self::ACAO_CANCELAR;
        }
        if ($this->isSituacao([self::SITUACAO_PAGO, self::SITUACAO_CONCLUIDO]) && $this->isPagamento(self::PAGAMENTO_APROVADO)
            && !$this->temEstornoDeDevolucao()
            && $this->isEnvio([self::ENVIO_POSTADO, self::ENVIO_ENTREGUE])) {
            $acoes[] = self::ACAO_DEVOLUCAO;
        }
        if ($this->isPagamento(self::PAGAMENTO_ESTORNO_PENDENTE) && !$this->isEstornoSolicitado()) {
            $acoes[] = self::ACAO_ESTORNAR;
        }
        return array_merge($acoes, $this->getAcoesDevolucao());
    }

    /**
     * Ações da devolução por arrependimento (precisa dela carregada): registrar o recebimento (com o pedido já postado ou entregue),
     * avaliar os itens (recebida) e recusar (solicitada ou recebida); antes da postagem a saída é cancelar o pedido.
     */
    private function getAcoesDevolucao() {
        $acoes = [];
        if ($this->devolucao === null) {
            return $acoes;
        }
        $enviado = $this->isEnvio([self::ENVIO_POSTADO, self::ENVIO_ENTREGUE, self::ENVIO_DEVOLUCAO]);
        if ($this->devolucao->isSolicitada() && $enviado && $this->isSituacao([self::SITUACAO_PAGO, self::SITUACAO_CONCLUIDO])) {
            $acoes[] = self::ACAO_RECEBER_DEVOLUCAO;
        }
        if ($this->devolucao->isRecebida()) {
            $acoes[] = self::ACAO_AVALIAR_DEVOLUCAO;
        }
        if ($this->devolucao->isAberta()) {
            $acoes[] = self::ACAO_RECUSAR_DEVOLUCAO;
        }
        // E45: depois da avaliação, o reembolso dos itens aceitos (devolução) ou o pedido de troca.
        $concluida = $this->devolucao->isConcluida() && $this->devolucao->isPorItem();
        if ($concluida && !$this->devolucao->isTroca() && $this->isPagamento(self::PAGAMENTO_APROVADO)
            && $this->devolucao->getValorEstornarCentavos() > $this->devolucao->getValorEstornadoCentavos()
            && (int) $this->devolucao->getEstorno() !== ModelDevolucao::ESTORNO_ESTORNADO) {
            $acoes[] = self::ACAO_ESTORNAR_DEVOLUCAO;
        }
        if ($concluida && $this->devolucao->isTroca() && $this->devolucao->getAceitasTotal() > 0 && !$this->isTroca()) {
            $acoes[] = self::ACAO_TROCAR_DEVOLUCAO;
        }
        return $acoes;
    }

    /**
     * A devolução já pediu estorno parcial dos itens (E45): o estorno total do pedido deixa de valer.
     */
    public function temEstornoDeDevolucao() {
        return $this->devolucao !== null && $this->devolucao->getEstorno() !== null;
    }

    /**
     * Fim do prazo do arrependimento (ou, com $dias, do prazo da categoria: 90 no defeito): dias corridos depois da entrega, até as 23:59:59 do último dia;
     * null enquanto não foi entregue (o direito vale).
     */
    public function getArrependimentoAte($dias = ModelDevolucao::PRAZO_DIAS) {
        if (!is_string($this->entregueEm)) {
            return null;
        }
        $tempo = strtotime($this->entregueEm . " +" . (int) $dias . " days");
        if ($tempo === false) {
            return null;
        }
        return date("Y-m-d", $tempo) . " 23:59:59";
    }

    /**
     * O cliente ainda pode desistir da compra: pedido pago ou concluído e dentro do prazo (não confere se já há devolução).
     */
    public function isArrependimentoPermitido() {
        if (!$this->isSituacao([self::SITUACAO_PAGO, self::SITUACAO_CONCLUIDO])) {
            return false;
        }
        $ate = $this->getArrependimentoAte();
        return $ate === null || $ate >= DateUtils::currentDateTime();
    }

    /**
     * O cliente pode pedir devolução ou troca por esta categoria (E45): pedido pago ou concluído, que não seja ele mesmo uma troca
     * e dentro do prazo da categoria contado da entrega (7 dias; 90 no defeito). Antes da entrega só vale o arrependimento.
     */
    public function isSolicitacaoPermitida($categoria) {
        if ($this->isTroca() || !$this->isSituacao([self::SITUACAO_PAGO, self::SITUACAO_CONCLUIDO])) {
            return false;
        }
        if (!is_string($this->entregueEm)) {
            return (int) $categoria === ModelDevolucao::CATEGORIA_ARREPENDIMENTO;
        }
        $ate = $this->getArrependimentoAte(ModelDevolucao::getPrazoDiasDaCategoria($categoria));
        return $ate !== null && $ate >= DateUtils::currentDateTime();
    }

    /**
     * Motivo de a solicitação de devolução ou troca (E45) não valer: pedido de troca, ainda não pago, antes da entrega (só o
     * arrependimento vale) ou prazo da categoria vencido.
     */
    public function getMensagemSolicitacaoNegada($categoria) {
        if ($this->isTroca()) {
            return "Um pedido de troca não pode ser devolvido nem trocado de novo.";
        }
        if (!$this->isSituacao([self::SITUACAO_PAGO, self::SITUACAO_CONCLUIDO])) {
            return "Só é possível pedir devolução ou troca de um pedido pago.";
        }
        if (!is_string($this->entregueEm)) {
            return "Este motivo só vale depois que o pedido for entregue. Antes da entrega você pode desistir da compra.";
        }
        return "O prazo de " . ModelDevolucao::getPrazoDiasDaCategoria($categoria) . " dias depois da entrega para este motivo terminou.";
    }

    /**
     * Cancelável: aguardando sem pagamento, pago ainda não postado, ou em revisão (pagamento aprovado sem baixa).
     */
    private function isCancelavel() {
        if ($this->isSituacao([self::SITUACAO_AGUARDANDO])) {
            return $this->isPagamento(self::PAGAMENTO_PENDENTE);
        }
        if ($this->isSituacao([self::SITUACAO_PAGO])) {
            return $this->isEnvio([self::ENVIO_AGUARDANDO, self::ENVIO_SEPARANDO]);
        }
        return $this->isSituacao([self::SITUACAO_REVISAO]);
    }

    /**
     * Estorno já aceito pelo Mercado Pago e aguardando a confirmação (E26; precisa da cobrança carregada): estornar de novo
     * não vale até o webhook ou a consulta confirmarem.
     */
    private function isEstornoSolicitado() {
        return $this->cobranca !== null && $this->cobranca->isEstornoSolicitado();
    }

    /** A ação está na lista de ações permitidas agora (getAcoes). */
    public function isAcaoPermitida($acao) {
        return in_array($acao, $this->getAcoes(), true);
    }

    /**
     * Motivo da recusa de uma ação fora da lista: cancelar depois de postar orienta a devolução.
     */
    public function getMensagemAcaoNegada($acao) {
        if ($acao === self::ACAO_CANCELAR && $this->isEnvio([self::ENVIO_POSTADO, self::ENVIO_ENTREGUE])) {
            return "O pedido já foi postado e não pode ser cancelado. Registre uma devolução.";
        }
        if ($acao === self::ACAO_ESTORNAR && $this->isEstornoSolicitado()) {
            return "O estorno já foi pedido ao Mercado Pago e aguarda a confirmação. Use Consultar pagamento.";
        }
        return "Esta ação não vale para a situação atual do pedido. Atualize a tela.";
    }

    /**
     * Código de rastreio: letras maiúsculas, números e hífen, de 4 a 40 caracteres.
     */
    public static function isRastreioValido($rastreio) {
        return is_string($rastreio) && preg_match("/^[A-Z0-9][A-Z0-9-]{3,39}$/", $rastreio) === 1;
    }

    /** Número da nota fiscal válido: 1 a 9 dígitos e maior que zero. */
    public static function isNotaNumeroValido($numero) {
        return is_string($numero) && preg_match("/^[0-9]{1,9}$/", $numero) === 1 && (int) $numero > 0;
    }

    /**
     * Chave da NF-e: 44 dígitos com o dígito verificador (módulo 11, pesos 2 a 9 da direita para a esquerda).
     */
    public static function isNotaChaveValida($chave) {
        if (!is_string($chave) || preg_match("/^[0-9]{" . self::TAMANHO_CHAVE_NOTA . "}$/", $chave) !== 1) {
            return false;
        }
        $soma = 0;
        $peso = 2;
        for ($posicao = 42; $posicao >= 0; $posicao--) {
            $soma += (int) $chave[$posicao] * $peso;
            $peso++;
            if ($peso > 9) {
                $peso = 2;
            }
        }
        $digito = 11 - ($soma % 11);
        if ($digito >= 10) {
            $digito = 0;
        }
        return $digito === (int) $chave[43];
    }

    /**
     * O número da nota gravado na chave (posições 26 a 34) confere com o número informado.
     */
    public static function isNotaDaChave($numero, $chave) {
        return (int) substr($chave, 25, 9) === (int) $numero;
    }

    /** Texto da situação do pagamento (null se desconhecida). */
    public function getPagamentoSituacaoDescricao() {
        if (isset(self::PAGAMENTOS[(int) $this->pagamentoSituacao])) {
            return self::PAGAMENTOS[(int) $this->pagamentoSituacao];
        }
        return null;
    }

    /** Texto da situação do envio, com os textos de retirada quando for o caso (null antes do pagamento). */
    public function getEnvioSituacaoDescricao() {
        if ($this->envioSituacao === null) {
            return null;
        }
        $envio = (int) $this->envioSituacao;
        if ($this->isRetirada() && isset(self::ENVIOS_RETIRADA[$envio])) {
            return self::ENVIOS_RETIRADA[$envio];
        }
        if (isset(self::ENVIOS[$envio])) {
            return self::ENVIOS[$envio];
        }
        return null;
    }

    /** Situação do envio para o JSON: inteiro, ou null antes do pagamento. */
    private function getEnvioSituacaoJson() {
        if ($this->envioSituacao === null) {
            return null;
        }
        return (int) $this->envioSituacao;
    }

    /**
     * Copia para a fotografia o meio de pagamento escolhido e, no PIX manual, os dados da conta (titular, banco e chave).
     */
    public function aplicarRecebimento($recebimento, $conta) {
        $this->pagamento = (int) $recebimento->getTipo();
        $this->idRecebimento = (int) $recebimento->getId();
        $this->recebimento = $recebimento->getNome();
        $this->instrucoes = $recebimento->getInstrucoes();
        $this->minutosPagamento = (int) $recebimento->getExpiracao();
        $this->descontoPagamentoCentesimos = $recebimento->getDescontoCentesimos();
        $this->pixTitular = null;
        $this->pixTipo = null;
        $this->pixChave = null;
        $this->pixBanco = null;
        if ($recebimento->isPixManual() && $conta !== null) {
            $this->pixTitular = $conta->getTitular();
            $this->pixTipo = (int) $conta->getTipoChave();
            $this->pixChave = $conta->getChave();
            $this->pixBanco = $conta->getBanco();
        }
        return $this;
    }

    /** Pago pelo PIX automático (Mercado Pago). */
    public function isPixAutomatico() {
        return (int) $this->pagamento === ModelRecebimento::TIPO_PIX_AUTOMATICO;
    }

    /** Pago com cartão (Mercado Pago). */
    public function isCartao() {
        return (int) $this->pagamento === ModelRecebimento::TIPO_CARTAO;
    }

    /**
     * Pago pelo Mercado Pago (PIX automático ou cartão): tem cobrança na tabela pagamento e passa pela conciliação.
     */
    public function isMercadoPago() {
        return $this->isPixAutomatico() || $this->isCartao();
    }

    /**
     * Minutos para pagar (e da reserva): os do meio de pagamento já aplicado (fotografia da compra); sem ele, o padrão do tipo.
     */
    public function getMinutosReserva() {
        if ($this->minutosPagamento !== null) {
            return $this->minutosPagamento;
        }
        if ($this->isPixAutomatico()) {
            return self::MINUTOS_RESERVA_PIX_AUTOMATICO;
        }
        if ($this->isCartao()) {
            return ModelRecebimento::EXPIRACAO_CARTAO;
        }
        return self::MINUTOS_RESERVA;
    }

    /**
     * Chave de idempotência no formato UUID (gerada pela tela a cada tentativa de checkout), já em minúsculas.
     */
    public static function isChaveValida($chave) {
        return is_string($chave) && preg_match("/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/", $chave) === 1;
    }

    /**
     * Telefone brasileiro só com dígitos: DDD + número (10 ou 11 dígitos).
     */
    public static function isTelefoneValido($telefone) {
        return is_string($telefone) && preg_match("/^[0-9]{10,11}$/", $telefone) === 1;
    }

    /** Confere se a situação é uma das constantes SITUACAO_*. */
    public static function isSituacaoValida($situacao) {
        return is_int($situacao) && isset(self::SITUACOES[$situacao]);
    }

    /** Confere se a UF está na lista UFS. */
    public static function isUfValida($uf) {
        return is_string($uf) && in_array($uf, self::UFS, true);
    }

    /**
     * Grava o subtotal bruto, os descontos (promoção, cupom e meio de pagamento) e o total com o frete, em centavos inteiros (regra D27 no CLAUDE.md).
     * total = bruto - desconto - promocaoDesconto - cupomDesconto - descontoPagamento + frete.
     */
    public function calcularTotais($freteCentavos) {
        $cobrado = [];
        $normal = [];
        foreach ($this->itens as $item) {
            $cobrado[] = Dinheiro::paraCentavos($item->getSubtotal());
            $normal[] = Dinheiro::multiplicar(Dinheiro::paraCentavos($item->getPrecoNormal()), $item->getQuantidade());
        }
        $subtotal = Dinheiro::somar($cobrado);
        $bruto = Dinheiro::somar($normal);
        $freteCentavos = (int) $freteCentavos;
        $promocaoCentavos = $this->calcularPromocoes($freteCentavos);
        if ($this->isPromocaoFrete()) {
            $freteCentavos = 0;
        }
        $cupomCentavos = 0;
        if ($this->cupomAplicado !== null) {
            $cupomCentavos = $this->calcularCupom($bruto, $subtotal - $promocaoCentavos, $freteCentavos);
            if ($this->cupomAplicado->isSubstituiPromocao()) {
                $subtotal = $bruto;
                $promocaoCentavos = $this->descartarPromocoes();
            }
            if ($this->cupomAplicado->isFreteGratis()) {
                $freteCentavos = 0;
            }
        }
        $desconto = $bruto - $subtotal;
        if ($desconto < 0) {
            $desconto = 0;
        }
        $this->subtotalBruto = Dinheiro::paraTexto($bruto);
        $descontoPagamento = Dinheiro::percentual($subtotal - $promocaoCentavos - $cupomCentavos, $this->descontoPagamentoCentesimos);
        $this->desconto = Dinheiro::paraTexto($desconto);
        $this->promocaoDesconto = Dinheiro::paraTexto($promocaoCentavos);
        $this->descontoPagamento = Dinheiro::paraTexto($descontoPagamento);
        $this->frete = Dinheiro::paraTexto($freteCentavos);
        $this->total = Dinheiro::paraTexto($bruto - $desconto - $promocaoCentavos - $cupomCentavos - $descontoPagamento + $freteCentavos);
        return $this;
    }

    /**
     * Ramo das promoções automáticas (E53) no calcularTotais: grava os nomes e o frete grátis (só se havia frete a zerar) e
     * devolve o desconto delas nos produtos em centavos. Sem promoção aplicada, tudo zerado.
     */
    private function calcularPromocoes($freteCentavos) {
        $this->promocaoNome = null;
        $this->promocaoFrete = 0;
        if ($this->descontoAplicado === null) {
            return 0;
        }
        if ($this->descontoAplicado->isFreteGratis() && $freteCentavos > 0) {
            $this->promocaoFrete = 1;
        }
        $this->promocaoNome = $this->descontoAplicado->getNomes(true, $this->isPromocaoFrete());
        foreach ($this->itens as $indice => $item) {
            $item->setDescontoPromocao(Dinheiro::paraTexto($this->descontoAplicado->getDescontoLinha($indice)));
        }
        return $this->descontoAplicado->getTotalCentavos();
    }

    /**
     * O cupom que vence a promoção (D27) leva os itens de volta ao preço normal: o desconto das promoções nos produtos some
     * (fica só o nome da promoção de frete grátis, que é independente). Devolve 0.
     */
    private function descartarPromocoes() {
        foreach ($this->itens as $item) {
            $item->setDescontoPromocao("0.00");
        }
        $this->promocaoNome = null;
        if ($this->descontoAplicado !== null) {
            $this->promocaoNome = $this->descontoAplicado->getNomes(false, $this->isPromocaoFrete());
        }
        return 0;
    }

    /**
     * Ramo do cupom (E52) no calcularTotais: grava a fotografia (código, desconto, frete grátis) e devolve o desconto em
     * centavos. Sem acumular, quando o cupom vence a promoção (D27) os itens voltam ao preço normal (a promoção não vale).
     */
    private function calcularCupom($bruto, $cobrado, $freteCentavos) {
        $cupom = $this->cupomAplicado;
        $cupom->calcularPrevia($bruto, $cobrado);
        if ($cupom->isSubstituiPromocao()) {
            foreach ($this->itens as $item) {
                $item->setPreco($item->getPrecoNormal());
                $item->setSubtotal(Dinheiro::paraTexto(Dinheiro::multiplicar(Dinheiro::paraCentavos($item->getPrecoNormal()), $item->getQuantidade())));
            }
        }
        $this->cupom = $cupom->getCodigo();
        $this->cupomDesconto = Dinheiro::paraTexto($cupom->getDescontoCentavos());
        $this->cupomFrete = 0;
        $this->freteDispensado = 0;
        if ($cupom->isFreteGratis()) {
            $this->cupomFrete = 1;
            $this->freteDispensado = $freteCentavos;
        }
        return $cupom->getDescontoCentavos();
    }

    /**
     * CPF para exibir: só os 6 dígitos do meio ("***.456.789-**"); o completo nunca sai do servidor.
     */
    public function getCpfMascarado() {
        if (!is_string($this->cpf) || strlen($this->cpf) !== 11) {
            return null;
        }
        return "***." . substr($this->cpf, 3, 3) . "." . substr($this->cpf, 6, 3) . "-**";
    }

    /**
     * Telefone para exibir: "(47) 99999-9999" (11 dígitos) ou "(47) 3333-4444" (10); outro tamanho volta como está.
     */
    public function getTelefoneFormatado() {
        $telefone = (string) $this->telefone;
        if (preg_match("/^(\d{2})(\d{4,5})(\d{4})$/", $telefone, $partes) !== 1) {
            return $telefone;
        }
        return "(" . $partes[1] . ") " . $partes[2] . "-" . $partes[3];
    }

    /**
     * Soma das quantidades dos itens carregados (a lista do painel mostra o total de peças).
     */
    public function getQuantidadeItens() {
        $total = 0;
        foreach ($this->itens as $item) {
            $total += (int) $item->getQuantidade();
        }
        return $total;
    }

    /** Texto da situação atual (expirado quando o prazo passou; null se desconhecida). */
    public function getSituacaoDescricao() {
        $situacao = $this->getSituacaoAtual();
        if (isset(self::SITUACOES[$situacao])) {
            return self::SITUACOES[$situacao];
        }
        return null;
    }

    /**
     * Recorte para a auditoria (mapa campo => valor): só as três situações. Nada do comprador (CPF, endereço, contato).
     */
    public function getRecorteAuditoria() {
        return [
            "situacao" => $this->getSituacaoDescricao(),
            "pagamento" => $this->getPagamentoSituacaoDescricao(),
            "envio" => $this->getEnvioSituacaoDescricao()
        ];
    }

    /**
     * Recorte do estorno para a auditoria (mapa campo => valor): o valor estornado em reais e o modo (Mercado Pago ou manual).
     */
    public static function getRecorteEstornoAuditoria($centavos, $automatico) {
        $modo = "Manual";
        if ($automatico) {
            $modo = "Mercado Pago";
        }
        return [
            "valorEstornado" => Dinheiro::paraDecimal($centavos),
            "modoEstorno" => $modo
        ];
    }

    /**
     * Recorte da auditoria da exportação em CSV (mapa campo => valor): só os filtros usados e o total de pedidos. O texto da
     * busca não vai (pode ser nome ou e-mail do comprador): só se houve busca. Nada do comprador.
     */
    public static function getRecorteExportacao($situacao, $de, $ate, $devolucao, $busca, $linhas) {
        $recorte = [];
        if ($situacao !== null) {
            $recorte["situacao"] = self::SITUACOES[(int) $situacao];
        }
        if ($de !== null) {
            $recorte["de"] = $de;
        }
        if ($ate !== null) {
            $recorte["ate"] = $ate;
        }
        if ($devolucao) {
            $recorte["devolucao"] = "Sim";
        }
        if ($busca !== null) {
            $recorte["busca"] = "Informada";
        }
        $recorte["linhas"] = (int) $linhas;
        return $recorte;
    }

    /**
     * Formato da API (dono do pedido): fotografia da compra com o CPF mascarado, situação atual, valores em reais e os itens;
     * a chave de idempotência não sai.
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        if ($this->resumido) {
            return $this->getJsonResumido();
        }
        $pixTipo = null;
        if ($this->pixTipo !== null) {
            $pixTipo = (int) $this->pixTipo;
        }
        $bruto = Dinheiro::paraCentavos($this->subtotalBruto);
        $desconto = Dinheiro::paraCentavos($this->desconto);
        $descontoPagamento = Dinheiro::paraCentavos($this->descontoPagamento);

        $json = [
            "id" => (int) $this->id,
            "idOriginal" => $this->getIdOriginalJson(),
            "situacao" => $this->getSituacaoAtual(),
            "situacaoDescricao" => $this->getSituacaoDescricao(),
            "pagamentoSituacao" => (int) $this->pagamentoSituacao,
            "pagamentoSituacaoDescricao" => $this->getPagamentoSituacaoDescricao(),
            "envioSituacao" => $this->getEnvioSituacaoJson(),
            "envioSituacaoDescricao" => $this->getEnvioSituacaoDescricao(),
            "rastreio" => $this->rastreio,
            "notaNumero" => $this->notaNumero,
            "notaChave" => $this->notaChave,
            "pagoEm" => $this->pagoEm,
            "postadoEm" => $this->postadoEm,
            "entregueEm" => $this->entregueEm,
            "canceladoEm" => $this->canceladoEm,
            "termosVersao" => $this->getVersaoJson($this->termosVersao),
            "privacidadeVersao" => $this->getVersaoJson($this->privacidadeVersao),
            "pagamento" => $this->recebimento,
            "pagamentoTipo" => (int) $this->pagamento,
            "instrucoes" => $this->instrucoes,
            "pixTitular" => $this->pixTitular,
            "pixTipo" => $pixTipo,
            "pixTipoDescricao" => ModelConta::getTipoChaveDescricao($this->pixTipo),
            "pixChave" => $this->pixChave,
            "pixBanco" => $this->pixBanco,
            "nome" => $this->nome,
            "email" => $this->email,
            "telefone" => $this->telefone,
            "cpf" => $this->getCpfMascarado(),
            "cep" => $this->cep,
            "logradouro" => $this->logradouro,
            "numero" => $this->numero,
            "complemento" => $this->complemento,
            "bairro" => $this->bairro,
            "cidade" => $this->cidade,
            "uf" => $this->uf,
            "transportadora" => $this->transportadora,
            "servico" => $this->servico,
            "prazo" => (int) $this->prazo,
            "retirada" => $this->isRetirada(),
            "localRetirada" => $this->localRetirada,
            "subtotalBruto" => Dinheiro::paraDecimal($bruto),
            "desconto" => Dinheiro::paraDecimal($desconto),
            "subtotal" => Dinheiro::paraDecimal($bruto - $desconto),
            "descontoPagamento" => Dinheiro::paraDecimal($descontoPagamento),
            "promocaoDesconto" => Dinheiro::paraDecimal(Dinheiro::paraCentavos($this->promocaoDesconto)),
            "promocaoNome" => $this->promocaoNome,
            "promocaoFrete" => $this->isPromocaoFrete(),
            "cupom" => $this->cupom,
            "cupomDesconto" => Dinheiro::paraDecimal(Dinheiro::paraCentavos($this->cupomDesconto)),
            "cupomFrete" => $this->isCupomFrete(),
            "frete" => Dinheiro::paraDecimal(Dinheiro::paraCentavos($this->frete)),
            "total" => Dinheiro::paraDecimal(Dinheiro::paraCentavos($this->total)),
            "expiraEm" => $this->expiraEm,
            "criadoEm" => $this->criadoEm,
            "itens" => $this->itens
        ];
        if ($this->historico !== null) {
            $json["historico"] = $this->historico;
        }
        if ($this->notificacoes !== null) {
            $json["notificacoes"] = $this->notificacoes;
        }
        if ($this->comAcoes) {
            $json["acoes"] = $this->getAcoes();
        }
        if ($this->cobranca !== null) {
            $json["cobranca"] = $this->cobranca;
        }
        if ($this->entregaCarregada) {
            $json["entrega"] = $this->entrega;
            if (!$this->etiquetaLigada) {
                $json["etiquetaLigada"] = false;
            }
        }
        if ($this->devolucaoCarregada) {
            $json["devolucao"] = $this->devolucao;
            $json["arrependimento"] = $this->devolucao === null && $this->isArrependimentoPermitido();
            $json["arrependimentoAte"] = $this->getArrependimentoAte();
            // E45: pode pedir devolução ou troca (arrependimento antes da entrega; depois, defeito até 90 dias) e até quando.
            $json["solicitacao"] = $this->solicitacaoLigada && $this->devolucao === null && ($this->isSolicitacaoPermitida(ModelDevolucao::CATEGORIA_ARREPENDIMENTO)
                || $this->isSolicitacaoPermitida(ModelDevolucao::CATEGORIA_DEFEITO));
            $json["solicitacaoAte"] = $this->getArrependimentoAte(ModelDevolucao::PRAZO_DEFEITO_DIAS);
        }
        return $json;
    }

    /** Id do pedido original para o JSON: inteiro, ou null. */
    private function getIdOriginalJson() {
        if ($this->idOriginal === null) {
            return null;
        }
        return (int) $this->idOriginal;
    }

    /**
     * Versão aceita como número; null nos pedidos anteriores ao aceite dos termos.
     */
    private function getVersaoJson($versao) {
        if ($versao === null) {
            return null;
        }
        return (int) $versao;
    }

    /**
     * Formato da lista do painel: só o que a tabela mostra (comprador, peças, total e situação atual).
     */
    private function getJsonResumido() {
        $devolucaoSituacao = null;
        $devolucaoTipo = null;
        if ($this->devolucao !== null) {
            $devolucaoSituacao = (int) $this->devolucao->getSituacao();
            $devolucaoTipo = (int) $this->devolucao->getTipo();
        }
        return [
            "id" => (int) $this->id,
            "idOriginal" => $this->getIdOriginalJson(),
            "situacao" => $this->getSituacaoAtual(),
            "situacaoDescricao" => $this->getSituacaoDescricao(),
            "pagamentoSituacao" => (int) $this->pagamentoSituacao,
            "pagamentoSituacaoDescricao" => $this->getPagamentoSituacaoDescricao(),
            "envioSituacao" => $this->getEnvioSituacaoJson(),
            "envioSituacaoDescricao" => $this->getEnvioSituacaoDescricao(),
            "nome" => $this->nome,
            "email" => $this->email,
            "quantidadeItens" => $this->getQuantidadeItens(),
            "pagoEm" => $this->pagoEm,
            "devolucaoSituacao" => $devolucaoSituacao,
            "devolucaoTipo" => $devolucaoTipo,
            "total" => Dinheiro::paraDecimal(Dinheiro::paraCentavos($this->total)),
            "expiraEm" => $this->expiraEm,
            "criadoEm" => $this->criadoEm
        ];
    }

}
