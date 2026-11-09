<?php

namespace Controller;

use Model\ModelConta;
use Model\ModelNotificacao;
use Model\ModelPagina;
use Model\ModelPedido;
use Persistencia\PersistenciaLoja;
use Persistencia\PersistenciaNotificacao;
use Persistencia\PersistenciaPagina;
use Throwable;
use Utils\DateUtils;
use Utils\Dinheiro;
use Utils\HttpStatus;
use Utils\Log;
use Utils\Mail;
use Utils\StringBuilder;

use const URL_SITE;

/**
 * E-mails dos pedidos. Quem muda o pedido chama registrar() dentro da transação do evento (a mensagem fica gravada e não
 * se perde) e enviar() só depois do commit; falha de envio vai para o Log e nunca desfaz o pedido. Os textos dos cinco
 * eventos ficam aqui (as ações do painel registram pago, enviado e cancelado; a expiração, cancelado; o arrependimento, o recibo
 * do cliente e a recusa da devolução). O painel lista as pendentes e com falha e
 * reenvia (só pendente ou com falha). Nenhuma mensagem leva CPF nem a chave interna do pedido.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ControllerNotificacao extends ControllerPadrao {

    const ROTA_PEDIDO = "/conta/pedido?id=";
    const ROTA_TROCAS = "/trocas";
    const FILTRO_ABERTAS = "abertas";
    const FILTRO_ENVIADAS = "enviadas";
    const FILTRO_TODAS = "todas";
    const MENSAGEM_NAO_ENCONTRADA = "E-mail não encontrado.";
    const MENSAGEM_JA_ENVIADO = "Este e-mail já foi enviado.";
    const MENSAGEM_EM_ENVIO = "Este e-mail está sendo enviado agora. Atualize a lista.";
    const MENSAGEM_FALHA_ENVIO = "Não foi possível enviar o e-mail agora. Ele continua na lista para novo reenvio.";
    const QUEBRA = "\n";

    /**
     * GET ?situacao=: "abertas" (padrão: pendentes e com falha), "enviadas" ou "todas"; paginado no servidor (pagina,
     * por_pagina, busca, ordem, direcao: ver lerPagina) e, sem ordem pedida, da mais nova para a mais antiga.
     */
    public function listar() {
        $filtro = $this->getQueryTexto("situacao");
        if ($filtro === null) {
            $filtro = self::FILTRO_ABERTAS;
        }
        $situacoes = $this->getSituacoes($filtro);
        if ($situacoes === null) {
            $this->responderErro("Filtro de situação inválido.", HttpStatus::UNPROCESSABLE_ENTITY);
            return;
        }
        $pagina = $this->lerPagina(PersistenciaNotificacao::ORDENS);
        if ($pagina === null) {
            return;
        }
        $persistencia = new PersistenciaNotificacao();
        $notificacoes = $persistencia->getPagina($situacoes, $pagina);
        if ($notificacoes === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderPagina($notificacoes, $pagina);
    }

    /**
     * POST: id. Reenvia a notificação pendente ou com falha e responde com ela atualizada; já enviada responde 422.
     * Se o envio falhar de novo, responde 503 (a tentativa fica contada na lista).
     */
    public function reenviar() {
        $id = $this->getInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        $persistencia = new PersistenciaNotificacao();
        $notificacao = $persistencia->getById($id);
        if ($notificacao === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($notificacao === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        if (!$notificacao->isReenviavel()) {
            $this->responderErro(self::MENSAGEM_JA_ENVIADO, HttpStatus::UNPROCESSABLE_ENTITY);
            return;
        }

        $enviado = $this->enviar($notificacao);
        if ($enviado === null) {
            $this->responderErro(self::MENSAGEM_EM_ENVIO, HttpStatus::CONFLICT);
            return;
        }
        if (!$enviado) {
            $this->responderErro(self::MENSAGEM_FALHA_ENVIO, HttpStatus::SERVICE_UNAVAILABLE);
            return;
        }
        $atual = $persistencia->getById($id);
        if ($atual === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($atual);
    }

    /**
     * Grava a notificação do evento do pedido (com os itens carregados), já com a mensagem montada. Chamar dentro da
     * transação do evento, que desfaz tudo se isto falhar. rastreio é só do evento enviado (opcional). Retorna a
     * notificação gravada (para enviar() depois do commit) ou null. O evento de arrependimento leva a devolução (recibo ou
     * recusa, conforme a situação dela).
     */
    public function registrar($pedido, $evento, $rastreio = null, $devolucao = null) {
        if (!ModelNotificacao::isEventoValido($evento)) {
            Log::erro("Evento de notificação inválido.");
            return null;
        }
        $persistenciaLoja = new PersistenciaLoja();
        $loja = $persistenciaLoja->getPublicaOuPadrao();
        $nomeLoja = $loja->getNome();
        $numero = (int) $pedido->getId();

        $notificacao = new ModelNotificacao();
        $notificacao->setIdPedido($numero);
        $notificacao->setEvento($evento);
        $notificacao->setEmail($pedido->getEmail());
        $notificacao->setAssunto(mb_substr($this->montarAssunto($evento, $numero, $nomeLoja, $devolucao), 0, ModelNotificacao::TAMANHO_ASSUNTO));
        $notificacao->setMensagem($this->montarMensagem($pedido, $evento, $loja, $rastreio, $devolucao));

        $persistencia = new PersistenciaNotificacao();
        if ($persistencia->insere($notificacao) === null) {
            return null;
        }
        return $notificacao;
    }

    /**
     * Envia a notificação (depois do commit ou no reenvio) e grava o resultado. Só uma requisição por vez passa a
     * tentativa: retorna null se outra já tomou a vez (ou a linha já foi enviada), true se enviou, false se falhou (o
     * motivo vai para o Log, sem dados pessoais). Nunca lança exceção.
     */
    public function enviar($notificacao) {
        $persistencia = new PersistenciaNotificacao();
        $id = (int) $notificacao->getId();
        if (!$persistencia->iniciarTentativa($id, (int) $notificacao->getTentativas())) {
            return null;
        }

        $enviado = false;
        try {
            $mail = new Mail();
            $mail->setPara($notificacao->getEmail());
            $mail->setAssunto($notificacao->getAssunto());
            $mail->setMensagem($notificacao->getMensagem());
            $enviado = $mail->enviar();
        } catch (Throwable $ex) {
            Log::erro("Erro ao enviar a notificação " . $id, $ex);
        }

        if (!$enviado) {
            Log::erro("Notificação " . $id . " não enviada (evento " . (int) $notificacao->getEvento() . ").");
        }
        if (!$persistencia->concluir($id, $enviado)) {
            Log::erro("Resultado do envio da notificação " . $id . " não gravado.");
        }
        return $enviado;
    }

    /**
     * Situações do filtro do painel, ou null se o filtro não existe.
     */
    private function getSituacoes($filtro) {
        if ($filtro === self::FILTRO_ABERTAS) {
            return [ModelNotificacao::SITUACAO_PENDENTE, ModelNotificacao::SITUACAO_FALHA];
        }
        if ($filtro === self::FILTRO_ENVIADAS) {
            return [ModelNotificacao::SITUACAO_ENVIADO];
        }
        if ($filtro === self::FILTRO_TODAS) {
            return [ModelNotificacao::SITUACAO_PENDENTE, ModelNotificacao::SITUACAO_ENVIADO, ModelNotificacao::SITUACAO_FALHA];
        }
        return null;
    }

    private function montarAssunto($evento, $numero, $nomeLoja, $devolucao) {
        $assunto = "Pedido nº " . $numero . " recebido";
        if ($evento === ModelNotificacao::EVENTO_PAGO) {
            $assunto = "Pagamento do pedido nº " . $numero . " confirmado";
        }
        if ($evento === ModelNotificacao::EVENTO_ENVIADO) {
            $assunto = "Pedido nº " . $numero . " enviado";
        }
        if ($evento === ModelNotificacao::EVENTO_CANCELADO) {
            $assunto = "Pedido nº " . $numero . " cancelado";
        }
        if ($evento === ModelNotificacao::EVENTO_ARREPENDIMENTO) {
            $assunto = "Desistência da compra do pedido nº " . $numero . " recebida";
            if ($devolucao !== null && $devolucao->isRecusada()) {
                $assunto = "Devolução do pedido nº " . $numero . " recusada";
            }
        }
        return $assunto . " - " . $nomeLoja;
    }

    private function montarMensagem($pedido, $evento, $loja, $rastreio, $devolucao) {
        $nomeLoja = $loja->getNome();
        $texto = StringBuilder::newInstance();
        $texto->append("Olá, " . $pedido->getNome() . "." . self::QUEBRA . self::QUEBRA);

        if ($evento === ModelNotificacao::EVENTO_RECEBIDO) {
            $this->montarRecebido($texto, $pedido, $nomeLoja);
        }
        if ($evento === ModelNotificacao::EVENTO_PAGO) {
            $texto->append("Recebemos o pagamento do seu pedido nº " . (int) $pedido->getId() . " na " . $nomeLoja
                . ". Já estamos separando os seus itens." . self::QUEBRA . self::QUEBRA);
            $this->montarResumo($texto, $pedido);
        }
        if ($evento === ModelNotificacao::EVENTO_ENVIADO) {
            $this->montarEnviado($texto, $pedido, $nomeLoja, $rastreio);
        }
        if ($evento === ModelNotificacao::EVENTO_CANCELADO) {
            $this->montarCancelado($texto, $pedido, $nomeLoja);
        }
        if ($evento === ModelNotificacao::EVENTO_ARREPENDIMENTO) {
            $this->montarArrependimento($texto, $pedido, $nomeLoja, $devolucao);
        }

        $texto->append("Acompanhe o pedido em:" . self::QUEBRA . URL_SITE . self::ROTA_PEDIDO . (int) $pedido->getId() . self::QUEBRA);
        if ($evento === ModelNotificacao::EVENTO_RECEBIDO) {
            if ($this->isTrocasAtiva()) {
                $texto->append(self::QUEBRA . "Trocas e devoluções:" . self::QUEBRA . URL_SITE . self::ROTA_TROCAS . self::QUEBRA);
            }
        }
        if ($evento === ModelNotificacao::EVENTO_RECEBIDO || $evento === ModelNotificacao::EVENTO_ARREPENDIMENTO) {
            $this->montarDadosLegais($texto, $loja);
        }
        return $texto->toString();
    }

    /**
     * A página de trocas e devoluções está visível na loja (ligada e com o liga/desliga geral ligado); só então o e-mail a cita.
     */
    private function isTrocasAtiva() {
        $persistenciaPagina = new PersistenciaPagina();
        $slugs = $persistenciaPagina->getSlugsAtivos();
        return $slugs !== null && in_array(ModelPagina::SLUG_TROCAS, $slugs, true);
    }

    /**
     * Rodapé do e-mail de pedido recebido com os dados legais da loja (razão social, CPF ou CNPJ, endereço e contato), só o
     * que estiver preenchido e não oculto (a loja recebida já vem sem os ocultos).
     */
    private function montarDadosLegais($texto, $loja) {
        $linhas = StringBuilder::newInstance();
        if ($loja->getRazaoSocial() !== null) {
            $linhas->append($loja->getRazaoSocial() . self::QUEBRA);
        }
        if ($loja->getDocumentoFormatado() !== null) {
            $linhas->append("CPF/CNPJ: " . $loja->getDocumentoFormatado() . self::QUEBRA);
        }
        if ($loja->getEnderecoLegal() !== null) {
            $linhas->append($loja->getEnderecoLegal() . self::QUEBRA);
        }
        if ($loja->getEmailContato() !== null) {
            $linhas->append("E-mail: " . $loja->getEmailContato() . self::QUEBRA);
        }
        if ($loja->getTelefoneContatoFormatado() !== null) {
            $linhas->append("Telefone: " . $loja->getTelefoneContatoFormatado() . self::QUEBRA);
        }
        if ($linhas->toString() === "") {
            return;
        }
        $texto->append(self::QUEBRA . "--" . self::QUEBRA . $linhas->toString());
    }

    private function montarRecebido($texto, $pedido, $nomeLoja) {
        $texto->append("Recebemos o seu pedido nº " . (int) $pedido->getId() . " na " . $nomeLoja . ". Obrigado pela compra!"
            . self::QUEBRA . self::QUEBRA);
        $this->montarResumo($texto, $pedido);

        $texto->append("Pagamento: " . $pedido->getRecebimento() . self::QUEBRA);
        if ($pedido->getInstrucoes() !== null) {
            $texto->append($pedido->getInstrucoes() . self::QUEBRA);
        }
        if ($pedido->getPixChave() !== null) {
            $tipoChave = "";
            if (isset(ModelConta::TIPOS_CHAVE[(int) $pedido->getPixTipo()])) {
                $tipoChave = " (" . ModelConta::TIPOS_CHAVE[(int) $pedido->getPixTipo()] . ")";
            }
            $texto->append("Chave PIX" . $tipoChave . ": " . $pedido->getPixChave() . self::QUEBRA);
            $texto->append("Titular: " . $pedido->getPixTitular() . self::QUEBRA);
            if ($pedido->getPixBanco() !== null) {
                $texto->append("Banco: " . $pedido->getPixBanco() . self::QUEBRA);
            }
            $texto->append("Valor: " . Dinheiro::paraReais(Dinheiro::paraCentavos($pedido->getTotal())) . self::QUEBRA);
        }
        $texto->append("Pague até: " . DateUtils::paraExibicao($pedido->getExpiraEm())
            . ". Depois desse prazo o pedido expira e os itens voltam para a venda." . self::QUEBRA . self::QUEBRA);
    }

    /**
     * Cancelamento pela loja ou por expiração do prazo; com o pagamento já aprovado, avisa que o valor será devolvido.
     */
    private function montarCancelado($texto, $pedido, $nomeLoja) {
        if ((int) $pedido->getSituacao() === ModelPedido::SITUACAO_EXPIRADO) {
            $texto->append("O prazo para pagar o seu pedido nº " . (int) $pedido->getId() . " na " . $nomeLoja
                . " terminou e ele foi cancelado. Os itens voltaram para a venda." . self::QUEBRA);
        } else {
            $texto->append("O seu pedido nº " . (int) $pedido->getId() . " na " . $nomeLoja . " foi cancelado." . self::QUEBRA);
        }
        if ((int) $pedido->getPagamentoSituacao() === ModelPedido::PAGAMENTO_ESTORNO_PENDENTE) {
            $texto->append("O valor pago será devolvido pela loja pelo mesmo meio de pagamento." . self::QUEBRA . self::QUEBRA);
            return;
        }
        $texto->append("Se você já fez o pagamento, fale com a loja para tratar do reembolso." . self::QUEBRA . self::QUEBRA);
    }

    /**
     * Desistência da compra: o recibo (protocolo, data e hora, motivo e próximos passos) ou, com a devolução recusada, a
     * justificativa da loja.
     */
    private function montarArrependimento($texto, $pedido, $nomeLoja, $devolucao) {
        $numero = (int) $pedido->getId();
        if ($devolucao === null) {
            return;
        }
        if ($devolucao->isRecusada()) {
            $texto->append("A loja " . $nomeLoja . " analisou a sua solicitação de devolução (protocolo " . $devolucao->getProtocolo()
                . ") do pedido nº " . $numero . " e não pôde aceitá-la." . self::QUEBRA);
            $texto->append("Motivo informado pela loja: " . $devolucao->getObservacao() . self::QUEBRA . self::QUEBRA);
            $texto->append("Em caso de dúvida, fale com a loja pelos contatos abaixo, citando o protocolo." . self::QUEBRA . self::QUEBRA);
            return;
        }
        $texto->append("Recebemos o seu pedido de desistência da compra do pedido nº " . $numero . " na " . $nomeLoja
            . " (direito de arrependimento, art. 49 do Código de Defesa do Consumidor)." . self::QUEBRA . self::QUEBRA);
        $texto->append("Protocolo: " . $devolucao->getProtocolo() . self::QUEBRA);
        $texto->append("Data e hora: " . DateUtils::paraExibicao($devolucao->getCriadoEm()) . self::QUEBRA);
        if ($devolucao->getMotivo() !== null) {
            $texto->append("Motivo: " . $devolucao->getMotivo() . self::QUEBRA);
        }
        $texto->append(self::QUEBRA . "Próximos passos:" . self::QUEBRA);
        $texto->append("- Se o pedido ainda não foi enviado, a loja cancela o pedido e devolve o valor pago pelo mesmo meio de pagamento."
            . self::QUEBRA);
        $texto->append("- Se já foi enviado ou entregue, devolva o produto à loja (fale com a loja pelos contatos abaixo para combinar a"
            . " devolução). Depois de receber e conferir os itens, a loja devolve o valor pago pelo mesmo meio de pagamento." . self::QUEBRA);
        $texto->append("Guarde este protocolo: ele é o seu comprovante." . self::QUEBRA . self::QUEBRA);
    }

    private function montarEnviado($texto, $pedido, $nomeLoja, $rastreio) {
        if ($pedido->isRetirada()) {
            $texto->append("O seu pedido nº " . (int) $pedido->getId() . " na " . $nomeLoja . " está pronto para retirada."
                . self::QUEBRA);
            if ($pedido->getLocalRetirada() !== null) {
                $texto->append("Local: " . $pedido->getLocalRetirada() . self::QUEBRA);
            }
            $texto->append(self::QUEBRA);
            return;
        }
        $texto->append("O seu pedido nº " . (int) $pedido->getId() . " na " . $nomeLoja . " foi enviado por "
            . $pedido->getTransportadora() . " (" . $pedido->getServico() . ")." . self::QUEBRA);
        if ($rastreio !== null && $rastreio !== "") {
            $texto->append("Código de rastreio: " . $rastreio . self::QUEBRA);
        }
        $texto->append(self::QUEBRA);
    }

    /**
     * Itens (nome, cor, tamanho, quantidade e preço), totais com desconto e frete, e a entrega ou retirada.
     */
    private function montarResumo($texto, $pedido) {
        $texto->append("Itens:" . self::QUEBRA);
        foreach ($pedido->getItens() as $item) {
            $texto->append("- " . $item->getProduto() . " (" . $item->getCor() . ", " . $item->getTamanho() . "): "
                . (int) $item->getQuantidade() . " x " . Dinheiro::paraReais(Dinheiro::paraCentavos($item->getPreco()))
                . " = " . Dinheiro::paraReais(Dinheiro::paraCentavos($item->getSubtotal())) . self::QUEBRA);
        }
        $texto->append(self::QUEBRA);

        $texto->append("Subtotal: " . Dinheiro::paraReais(Dinheiro::paraCentavos($pedido->getSubtotalBruto())) . self::QUEBRA);
        if (Dinheiro::paraCentavos($pedido->getDesconto()) > 0) {
            $texto->append("Desconto: -" . Dinheiro::paraReais(Dinheiro::paraCentavos($pedido->getDesconto())) . self::QUEBRA);
        }
        $texto->append("Frete: " . Dinheiro::paraReais(Dinheiro::paraCentavos($pedido->getFrete())) . self::QUEBRA);
        $texto->append("Total: " . Dinheiro::paraReais(Dinheiro::paraCentavos($pedido->getTotal())) . self::QUEBRA . self::QUEBRA);

        if ($pedido->isRetirada()) {
            $texto->append("Retirada na loja");
            if ($pedido->getLocalRetirada() !== null) {
                $texto->append(": " . $pedido->getLocalRetirada());
            }
            $texto->append(self::QUEBRA . self::QUEBRA);
            return;
        }
        $texto->append("Entrega: " . $pedido->getTransportadora() . " (" . $pedido->getServico() . "), prazo de "
            . (int) $pedido->getPrazo() . " dia(s) útil(eis) após a postagem." . self::QUEBRA);
        $endereco = $pedido->getLogradouro() . ", " . $pedido->getNumero();
        if ($pedido->getComplemento() !== null) {
            $endereco .= " - " . $pedido->getComplemento();
        }
        $texto->append($endereco . self::QUEBRA);
        $texto->append($pedido->getBairro() . ", " . $pedido->getCidade() . "/" . $pedido->getUf() . self::QUEBRA);
        $texto->append("CEP " . substr((string) $pedido->getCep(), 0, 5) . "-" . substr((string) $pedido->getCep(), 5)
            . self::QUEBRA . self::QUEBRA);
    }

}
