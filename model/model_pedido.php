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
    const TAMANHO_RASTREIO = 40;
    const TAMANHO_CHAVE_NOTA = 44;
    const MINUTOS_RESERVA = 120;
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

    public function getSituacao() {
        return $this->situacao;
    }

    public function setSituacao($situacao) {
        $this->situacao = $situacao;
        return $this;
    }

    public function getPagamentoSituacao() {
        return $this->pagamentoSituacao;
    }

    public function setPagamentoSituacao($pagamentoSituacao) {
        $this->pagamentoSituacao = $pagamentoSituacao;
        return $this;
    }

    public function getEnvioSituacao() {
        return $this->envioSituacao;
    }

    public function setEnvioSituacao($envioSituacao) {
        $this->envioSituacao = $envioSituacao;
        return $this;
    }

    public function getPagamento() {
        return $this->pagamento;
    }

    public function setPagamento($pagamento) {
        $this->pagamento = $pagamento;
        return $this;
    }

    public function getIdRecebimento() {
        return $this->idRecebimento;
    }

    public function setIdRecebimento($idRecebimento) {
        $this->idRecebimento = $idRecebimento;
        return $this;
    }

    public function getRecebimento() {
        return $this->recebimento;
    }

    public function setRecebimento($recebimento) {
        $this->recebimento = $recebimento;
        return $this;
    }

    public function getInstrucoes() {
        return $this->instrucoes;
    }

    public function setInstrucoes($instrucoes) {
        $this->instrucoes = $instrucoes;
        return $this;
    }

    public function getPixTitular() {
        return $this->pixTitular;
    }

    public function setPixTitular($pixTitular) {
        $this->pixTitular = $pixTitular;
        return $this;
    }

    public function getPixTipo() {
        return $this->pixTipo;
    }

    public function setPixTipo($pixTipo) {
        $this->pixTipo = $pixTipo;
        return $this;
    }

    public function getPixChave() {
        return $this->pixChave;
    }

    public function setPixChave($pixChave) {
        $this->pixChave = $pixChave;
        return $this;
    }

    public function getPixBanco() {
        return $this->pixBanco;
    }

    public function setPixBanco($pixBanco) {
        $this->pixBanco = $pixBanco;
        return $this;
    }

    public function getChave() {
        return $this->chave;
    }

    public function setChave($chave) {
        $this->chave = $chave;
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

    public function getTelefone() {
        return $this->telefone;
    }

    public function setTelefone($telefone) {
        $this->telefone = $telefone;
        return $this;
    }

    public function getTermosVersao() {
        return $this->termosVersao;
    }

    public function setTermosVersao($termosVersao) {
        $this->termosVersao = $termosVersao;
        return $this;
    }

    public function getPrivacidadeVersao() {
        return $this->privacidadeVersao;
    }

    public function setPrivacidadeVersao($privacidadeVersao) {
        $this->privacidadeVersao = $privacidadeVersao;
        return $this;
    }

    public function getCpf() {
        return $this->cpf;
    }

    public function setCpf($cpf) {
        $this->cpf = $cpf;
        return $this;
    }

    public function getCep() {
        return $this->cep;
    }

    public function setCep($cep) {
        $this->cep = $cep;
        return $this;
    }

    public function getLogradouro() {
        return $this->logradouro;
    }

    public function setLogradouro($logradouro) {
        $this->logradouro = $logradouro;
        return $this;
    }

    public function getNumero() {
        return $this->numero;
    }

    public function setNumero($numero) {
        $this->numero = $numero;
        return $this;
    }

    public function getComplemento() {
        return $this->complemento;
    }

    public function setComplemento($complemento) {
        $this->complemento = $complemento;
        return $this;
    }

    public function getBairro() {
        return $this->bairro;
    }

    public function setBairro($bairro) {
        $this->bairro = $bairro;
        return $this;
    }

    public function getCidade() {
        return $this->cidade;
    }

    public function setCidade($cidade) {
        $this->cidade = $cidade;
        return $this;
    }

    public function getUf() {
        return $this->uf;
    }

    public function setUf($uf) {
        $this->uf = $uf;
        return $this;
    }

    public function getIdTransportadora() {
        return $this->idTransportadora;
    }

    public function setIdTransportadora($idTransportadora) {
        $this->idTransportadora = $idTransportadora;
        return $this;
    }

    public function getTransportadora() {
        return $this->transportadora;
    }

    public function setTransportadora($transportadora) {
        $this->transportadora = $transportadora;
        return $this;
    }

    public function getServico() {
        return $this->servico;
    }

    public function setServico($servico) {
        $this->servico = $servico;
        return $this;
    }

    public function getPrazo() {
        return $this->prazo;
    }

    public function setPrazo($prazo) {
        $this->prazo = $prazo;
        return $this;
    }

    public function getRetirada() {
        return $this->retirada;
    }

    public function setRetirada($retirada) {
        $this->retirada = $retirada;
        return $this;
    }

    public function getLocalRetirada() {
        return $this->localRetirada;
    }

    public function setLocalRetirada($localRetirada) {
        $this->localRetirada = $localRetirada;
        return $this;
    }

    public function getSubtotalBruto() {
        return $this->subtotalBruto;
    }

    public function setSubtotalBruto($subtotalBruto) {
        $this->subtotalBruto = $subtotalBruto;
        return $this;
    }

    public function getDesconto() {
        return $this->desconto;
    }

    public function setDesconto($desconto) {
        $this->desconto = $desconto;
        return $this;
    }

    public function getFrete() {
        return $this->frete;
    }

    public function setFrete($frete) {
        $this->frete = $frete;
        return $this;
    }

    public function getTotal() {
        return $this->total;
    }

    public function setTotal($total) {
        $this->total = $total;
        return $this;
    }

    public function getExpiraEm() {
        return $this->expiraEm;
    }

    public function setExpiraEm($expiraEm) {
        $this->expiraEm = $expiraEm;
        return $this;
    }

    public function getRastreio() {
        return $this->rastreio;
    }

    public function setRastreio($rastreio) {
        $this->rastreio = $rastreio;
        return $this;
    }

    public function getNotaNumero() {
        return $this->notaNumero;
    }

    public function setNotaNumero($notaNumero) {
        $this->notaNumero = $notaNumero;
        return $this;
    }

    public function getNotaChave() {
        return $this->notaChave;
    }

    public function setNotaChave($notaChave) {
        $this->notaChave = $notaChave;
        return $this;
    }

    public function getPagoEm() {
        return $this->pagoEm;
    }

    public function setPagoEm($pagoEm) {
        $this->pagoEm = $pagoEm;
        return $this;
    }

    public function getPostadoEm() {
        return $this->postadoEm;
    }

    public function setPostadoEm($postadoEm) {
        $this->postadoEm = $postadoEm;
        return $this;
    }

    public function getEntregueEm() {
        return $this->entregueEm;
    }

    public function setEntregueEm($entregueEm) {
        $this->entregueEm = $entregueEm;
        return $this;
    }

    public function getCanceladoEm() {
        return $this->canceladoEm;
    }

    public function setCanceladoEm($canceladoEm) {
        $this->canceladoEm = $canceladoEm;
        return $this;
    }

    public function getCriadoEm() {
        return $this->criadoEm;
    }

    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    public function getAtualizadoEm() {
        return $this->atualizadoEm;
    }

    public function setAtualizadoEm($atualizadoEm) {
        $this->atualizadoEm = $atualizadoEm;
        return $this;
    }

    public function getItens() {
        return $this->itens;
    }

    public function setItens($itens) {
        $this->itens = $itens;
        return $this;
    }

    public function getHistorico() {
        return $this->historico;
    }

    public function setHistorico($historico) {
        $this->historico = $historico;
        return $this;
    }

    public function getNotificacoes() {
        return $this->notificacoes;
    }

    public function setNotificacoes($notificacoes) {
        $this->notificacoes = $notificacoes;
        return $this;
    }

    public function isComAcoes() {
        return $this->comAcoes;
    }

    public function setComAcoes($comAcoes) {
        $this->comAcoes = $comAcoes;
        return $this;
    }

    public function isResumido() {
        return $this->resumido;
    }

    public function setResumido($resumido) {
        $this->resumido = $resumido;
        return $this;
    }

    public function getDevolucao() {
        return $this->devolucao;
    }

    public function setDevolucao($devolucao) {
        $this->devolucao = $devolucao;
        $this->devolucaoCarregada = true;
        return $this;
    }

    public function isRetirada() {
        return (int) $this->retirada === 1;
    }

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

    private function isEnvio($envios) {
        return $this->envioSituacao !== null && in_array((int) $this->envioSituacao, $envios, true);
    }

    private function isPagamento($pagamento) {
        return (int) $this->pagamentoSituacao === $pagamento;
    }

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
            && $this->isEnvio([self::ENVIO_POSTADO, self::ENVIO_ENTREGUE])) {
            $acoes[] = self::ACAO_DEVOLUCAO;
        }
        if ($this->isPagamento(self::PAGAMENTO_ESTORNO_PENDENTE)) {
            $acoes[] = self::ACAO_ESTORNAR;
        }
        return array_merge($acoes, $this->getAcoesDevolucao());
    }

    /**
     * Ações da devolução por arrependimento (precisa da devolução carregada): registrar o recebimento (solicitada, com o
     * pedido já postado ou entregue; antes da postagem a saída é cancelar o pedido), avaliar os itens (recebida) e recusar
     * (solicitada ou recebida).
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
        return $acoes;
    }

    /**
     * Fim do prazo do arrependimento: 7 dias corridos depois da entrega; null enquanto não foi entregue (o direito vale).
     */
    public function getArrependimentoAte() {
        if (!is_string($this->entregueEm)) {
            return null;
        }
        $tempo = strtotime($this->entregueEm . " +" . ModelDevolucao::PRAZO_DIAS . " days");
        if ($tempo === false) {
            return null;
        }
        return date(DateUtils::FORMATO_DATA_HORA, $tempo);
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
        return "Esta ação não vale para a situação atual do pedido. Atualize a tela.";
    }

    /**
     * Código de rastreio: letras maiúsculas, números e hífen, de 4 a 40 caracteres.
     */
    public static function isRastreioValido($rastreio) {
        return is_string($rastreio) && preg_match("/^[A-Z0-9][A-Z0-9-]{3,39}$/", $rastreio) === 1;
    }

    public static function isNotaNumeroValido($numero) {
        return is_string($numero) && preg_match("/^[0-9]{1,9}$/", $numero) === 1 && (int) $numero > 0;
    }

    /**
     * Chave da NF-e: 44 dígitos com o dígito verificador (módulo 11, pesos 2 a 9 da direita para a esquerda).
     */
    public static function isNotaChaveValida($chave) {
        if (!is_string($chave) || preg_match("/^[0-9]{44}$/", $chave) !== 1) {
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

    public function getPagamentoSituacaoDescricao() {
        if (isset(self::PAGAMENTOS[(int) $this->pagamentoSituacao])) {
            return self::PAGAMENTOS[(int) $this->pagamentoSituacao];
        }
        return null;
    }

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

    public static function isSituacaoValida($situacao) {
        return is_int($situacao) && isset(self::SITUACOES[$situacao]);
    }

    public static function isUfValida($uf) {
        return is_string($uf) && in_array($uf, self::UFS, true);
    }

    /**
     * Soma os subtotais dos itens (preço cobrado e preço normal) e grava subtotal bruto, desconto e total com o frete.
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
        $desconto = $bruto - $subtotal;
        if ($desconto < 0) {
            $desconto = 0;
        }
        $this->subtotalBruto = Dinheiro::paraTexto($bruto);
        $this->desconto = Dinheiro::paraTexto($desconto);
        $this->frete = Dinheiro::paraTexto($freteCentavos);
        $this->total = Dinheiro::paraTexto($bruto - $desconto + (int) $freteCentavos);
        return $this;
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
     * Formato da API (dono do pedido): os dados da fotografia com o CPF mascarado, a situação atual (expirado quando o prazo
     * passou), o meio de pagamento com as instruções e a chave PIX gravadas na compra, valores em reais (subtotal = bruto
     * menos o desconto) e os itens. A chave de idempotência não sai.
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

        $json = [
            "id" => (int) $this->id,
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
        if ($this->devolucaoCarregada) {
            $json["devolucao"] = $this->devolucao;
            $json["arrependimento"] = $this->devolucao === null && $this->isArrependimentoPermitido();
            $json["arrependimentoAte"] = $this->getArrependimentoAte();
        }
        return $json;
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
        if ($this->devolucao !== null) {
            $devolucaoSituacao = (int) $this->devolucao->getSituacao();
        }
        return [
            "id" => (int) $this->id,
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
            "total" => Dinheiro::paraDecimal(Dinheiro::paraCentavos($this->total)),
            "expiraEm" => $this->expiraEm,
            "criadoEm" => $this->criadoEm
        ];
    }

}
