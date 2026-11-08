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
 * As situações abaixo são as da E07; a E13 acrescenta as do preparo e do envio. itens é relacionamento (não é coluna).
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ModelPedido implements JsonSerializable {

    const SITUACAO_AGUARDANDO = 1;
    const SITUACAO_PAGO = 2;
    const SITUACAO_CANCELADO = 3;
    const SITUACAO_EXPIRADO = 4;
    const SITUACOES = [
        self::SITUACAO_AGUARDANDO => "Aguardando pagamento",
        self::SITUACAO_PAGO => "Pago",
        self::SITUACAO_CANCELADO => "Cancelado",
        self::SITUACAO_EXPIRADO => "Expirado"
    ];
    const MINUTOS_RESERVA = 120;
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
    private $criadoEm;
    private $atualizadoEm;

    // Relacionamentos: não são colunas, a persistência não grava. historico e notificacoes só vêm no detalhe do painel (null:
    // não carregados, e então não saem no JSON). resumido é o formato enxuto da lista do painel.
    private $itens = [];
    private $historico = null;
    private $notificacoes = null;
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

    public function getSituacao() {
        return $this->situacao;
    }

    public function setSituacao($situacao) {
        $this->situacao = $situacao;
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

    public function isResumido() {
        return $this->resumido;
    }

    public function setResumido($resumido) {
        $this->resumido = $resumido;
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
        return $json;
    }

    /**
     * Formato da lista do painel: só o que a tabela mostra (comprador, peças, total e situação atual).
     */
    private function getJsonResumido() {
        return [
            "id" => (int) $this->id,
            "situacao" => $this->getSituacaoAtual(),
            "situacaoDescricao" => $this->getSituacaoDescricao(),
            "nome" => $this->nome,
            "email" => $this->email,
            "quantidadeItens" => $this->getQuantidadeItens(),
            "total" => Dinheiro::paraDecimal(Dinheiro::paraCentavos($this->total)),
            "expiraEm" => $this->expiraEm,
            "criadoEm" => $this->criadoEm
        ];
    }

}
