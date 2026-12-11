<?php

namespace Controller;

use Model\ModelAviso;
use Model\ModelChamado;
use Model\ModelConta;
use Model\ModelDevolucao;
use Model\ModelInscricao;
use Model\ModelNotificacao;
use Model\ModelPagina;
use Model\ModelPedido;
use Model\ModelUsuario;
use Persistencia\PersistenciaAviso;
use Persistencia\PersistenciaInscricao;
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
    const MENSAGEM_DESTINATARIO_CANCELOU = "O destinatário cancelou a inscrição.";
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
        $verCampanhas = self::getUsuarioLogado()->temPermissao(ModelUsuario::AREA_CAMPANHAS);
        $notificacoes = $persistencia->getPagina($situacoes, $pagina, $verCampanhas);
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
        // A lista de campanhas (inclusive visitantes) é só de quem tem a área Campanhas: para os demais nem existe.
        if ((int) $notificacao->getEvento() === ModelNotificacao::EVENTO_CAMPANHA && !self::getUsuarioLogado()->temPermissao(ModelUsuario::AREA_CAMPANHAS)) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        if (!$notificacao->isReenviavel()) {
            $this->responderErro(self::MENSAGEM_JA_ENVIADO, HttpStatus::UNPROCESSABLE_ENTITY);
            return;
        }
        $permitido = $this->isDestinatarioAtivo($notificacao);
        if ($permitido === null) {
            $this->responderErroInterno();
            return;
        }
        if (!$permitido) {
            $this->responderErro(self::MENSAGEM_DESTINATARIO_CANCELOU, HttpStatus::UNPROCESSABLE_ENTITY);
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
     * Confere de novo antes de enviar ou reenviar se o destinatário ainda pode receber (newsletter confirmada, aviso de reposição não cancelado).
     * true se pode, false se cancelou, null se deu erro.
     */
    public function isDestinatarioAtivo($notificacao) {
        $evento = (int) $notificacao->getEvento();
        if ($evento === ModelNotificacao::EVENTO_CARRINHO || $evento === ModelNotificacao::EVENTO_CAMPANHA) {
            $persistenciaInscricao = new PersistenciaInscricao();
            $inscricao = $persistenciaInscricao->getByEmail(mb_strtolower($notificacao->getEmail()));
            if ($inscricao === null && $persistenciaInscricao->isErro()) {
                return null;
            }
            return $inscricao !== null && (int) $inscricao->getSituacao() === ModelInscricao::SITUACAO_CONFIRMADA;
        }
        if ($evento === ModelNotificacao::EVENTO_REPOSICAO) {
            $persistenciaAviso = new PersistenciaAviso();
            return $persistenciaAviso->isAtivoPorEmail($notificacao->getEmail());
        }
        return true;
    }

    /**
     * Grava a notificação do evento do pedido com a mensagem montada; chamar dentro da transação do evento (desfaz tudo se falhar).
     * Devolve a notificação para enviar() depois do commit, ou null; rastreio é só do evento enviado e devolucao do arrependimento.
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
     * E51: grava o e-mail de reposição do aviso (sem pedido) com o link do produto e o de descadastro; dentro da transação da entrada de estoque.
     * Devolve a notificação para enviar() depois do commit, ou null.
     */
    public function registrarReposicao($aviso, $loja, $token) {
        $nomeLoja = $loja->getNome();
        $texto = StringBuilder::newInstance();
        $texto->append("Olá!" . self::QUEBRA . self::QUEBRA);
        $texto->append("O produto que você pediu para ser avisado voltou ao estoque na " . $nomeLoja . ":" . self::QUEBRA . self::QUEBRA);
        $texto->append($aviso->getProduto() . self::QUEBRA);
        $texto->append("Cor: " . $aviso->getCor() . " | Tamanho: " . $aviso->getTamanho() . self::QUEBRA . self::QUEBRA);
        $texto->append("Veja na loja:" . self::QUEBRA . URL_SITE . $aviso->getCaminhoProduto() . self::QUEBRA . self::QUEBRA);
        $texto->append("O estoque é limitado e pode acabar de novo: quem chegar primeiro leva." . self::QUEBRA . self::QUEBRA);
        $texto->append("Você recebe este aviso uma única vez, porque pediu \"Avise-me quando chegar\". Para não receber mais avisos de reposição:"
            . self::QUEBRA . URL_SITE . ModelAviso::ROTA_CANCELAR . $token . self::QUEBRA);

        $notificacao = new ModelNotificacao();
        $notificacao->setIdPedido(null);
        $notificacao->setEvento(ModelNotificacao::EVENTO_REPOSICAO);
        $notificacao->setEmail($aviso->getEmail());
        $notificacao->setAssunto(mb_substr("Voltou ao estoque: " . $aviso->getProduto() . " - " . $nomeLoja, 0, ModelNotificacao::TAMANHO_ASSUNTO));
        $notificacao->setMensagem($texto->toString());
        $persistencia = new PersistenciaNotificacao();
        if ($persistencia->insere($notificacao) === null) {
            return null;
        }
        return $notificacao;
    }

    /**
     * E58: grava o e-mail de confirmação de recebimento do chamado (protocolo, assunto, prazo e link); dentro da transação da abertura.
     * Devolve a notificação para enviar() depois do commit, ou null.
     */
    public function registrarAtendimento($chamado, $email, $nomeLoja) {
        $texto = StringBuilder::newInstance();
        $texto->append("Recebemos o seu contato na " . $nomeLoja . "." . self::QUEBRA . self::QUEBRA);
        $texto->append("Protocolo: " . $chamado->getProtocolo() . self::QUEBRA);
        $texto->append("Assunto: " . $chamado->getAssunto() . self::QUEBRA);
        $texto->append("Prazo para a nossa resposta: " . DateUtils::paraExibicao($chamado->getPrazoEm()) . self::QUEBRA . self::QUEBRA);
        $texto->append("Acompanhe e responda pelo link:" . self::QUEBRA . URL_SITE . ModelChamado::ROTA_CHAMADO . (int) $chamado->getId() . self::QUEBRA);

        $notificacao = new ModelNotificacao();
        $notificacao->setIdPedido($chamado->getIdPedido());
        $notificacao->setEvento(ModelNotificacao::EVENTO_ATENDIMENTO);
        $notificacao->setEmail($email);
        $notificacao->setAssunto(mb_substr("Recebemos seu contato (protocolo " . $chamado->getProtocolo() . ") - " . $nomeLoja, 0, ModelNotificacao::TAMANHO_ASSUNTO));
        $notificacao->setMensagem($texto->toString());
        $persistencia = new PersistenciaNotificacao();
        if ($persistencia->insere($notificacao) === null) {
            return null;
        }
        return $notificacao;
    }

    /**
     * E58: grava o e-mail de aviso de resposta do chamado (protocolo, assunto e link, sem o texto); dentro da transação da resposta.
     * Devolve a notificação para enviar() depois do commit, ou null.
     */
    public function registrarRespostaAtendimento($chamado, $email, $nomeLoja) {
        $texto = StringBuilder::newInstance();
        $texto->append("Respondemos o seu chamado na " . $nomeLoja . "." . self::QUEBRA . self::QUEBRA);
        $texto->append("Protocolo: " . $chamado->getProtocolo() . self::QUEBRA);
        $texto->append("Assunto: " . $chamado->getAssunto() . self::QUEBRA . self::QUEBRA);
        $texto->append("Leia a resposta e, se precisar, responda pelo link:" . self::QUEBRA . URL_SITE . ModelChamado::ROTA_CHAMADO . (int) $chamado->getId() . self::QUEBRA);

        $notificacao = new ModelNotificacao();
        $notificacao->setIdPedido($chamado->getIdPedido());
        $notificacao->setEvento(ModelNotificacao::EVENTO_ATENDIMENTO);
        $notificacao->setEmail($email);
        $notificacao->setAssunto(mb_substr("Respondemos o seu chamado " . $chamado->getProtocolo() . " - " . $nomeLoja, 0, ModelNotificacao::TAMANHO_ASSUNTO));
        $notificacao->setMensagem($texto->toString());
        $persistencia = new PersistenciaNotificacao();
        if ($persistencia->insere($notificacao) === null) {
            return null;
        }
        return $notificacao;
    }

    /**
     * E58: grava o e-mail de aviso de resposta à dúvida sobre o produto (nome e link, sem pergunta nem resposta); dentro da transação da publicação.
     * Devolve a notificação para enviar() depois do commit, ou null.
     */
    public function registrarRespostaDuvida($duvida, $email, $nomeLoja) {
        $texto = StringBuilder::newInstance();
        $texto->append("Respondemos a sua pergunta sobre " . $duvida->getProduto() . " na " . $nomeLoja . "." . self::QUEBRA . self::QUEBRA);
        $texto->append("Veja a resposta na página do produto:" . self::QUEBRA . URL_SITE . $duvida->getCaminhoProduto() . self::QUEBRA);

        $notificacao = new ModelNotificacao();
        $notificacao->setEvento(ModelNotificacao::EVENTO_ATENDIMENTO);
        $notificacao->setEmail($email);
        $notificacao->setAssunto(mb_substr("Respondemos a sua pergunta sobre " . $duvida->getProduto() . " - " . $nomeLoja, 0, ModelNotificacao::TAMANHO_ASSUNTO));
        $notificacao->setMensagem($texto->toString());
        $persistencia = new PersistenciaNotificacao();
        if ($persistencia->insere($notificacao) === null) {
            return null;
        }
        return $notificacao;
    }

    /**
     * E56: grava o e-mail da campanha para uma inscrição confirmada (mensagem do Dono, motivo e link de descadastro); dentro da transação do lote.
     * Devolve a notificação, false se o e-mail já tinha a campanha (UNIQUE) ou null se falhou.
     */
    public function registrarCampanha($campanha, $inscricao, $nomeLoja) {
        $link = $inscricao->getLinkDescadastro();
        if ($link === null) {
            return null;
        }
        $texto = StringBuilder::newInstance();
        $texto->append(trim((string) $campanha->getMensagem()) . self::QUEBRA . self::QUEBRA . "--" . self::QUEBRA);
        $texto->append("Você recebe este e-mail porque aceitou receber novidades da " . $nomeLoja . ". Para não receber mais:"
            . self::QUEBRA . $link . self::QUEBRA);

        $notificacao = new ModelNotificacao();
        $notificacao->setIdPedido(null);
        $notificacao->setIdCampanha((int) $campanha->getId());
        $notificacao->setEvento(ModelNotificacao::EVENTO_CAMPANHA);
        $notificacao->setEmail($inscricao->getEmail());
        $notificacao->setAssunto(mb_substr((string) $campanha->getAssunto(), 0, ModelNotificacao::TAMANHO_ASSUNTO));
        $notificacao->setMensagem($texto->toString());
        $persistencia = new PersistenciaNotificacao();
        if ($persistencia->insere($notificacao) === null) {
            if ($persistencia->isDuplicidade()) {
                return false;
            }
            return null;
        }
        return $notificacao;
    }

    /**
     * Envia a notificação e grava o resultado; só uma requisição por vez toma a tentativa: null se outra já tomou ou já foi enviada.
     * true se enviou, false se falhou (motivo no Log, sem dados pessoais); nunca lança exceção.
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

    /**
     * Monta o assunto do e-mail conforme o evento, com o nome da loja.
     */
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
        if ($evento === ModelNotificacao::EVENTO_ESTORNADO) {
            $assunto = "Valor do pedido nº " . $numero . " estornado";
        }
        if ($evento === ModelNotificacao::EVENTO_ARREPENDIMENTO) {
            $assunto = "Desistência da compra do pedido nº " . $numero . " recebida";
            if ($devolucao !== null && $devolucao->isPorItem()) {
                $assunto = $devolucao->getTipoDescricao() . " do pedido nº " . $numero . " recebida";
                if ((int) $devolucao->getSituacao() === ModelDevolucao::SITUACAO_TROCADA) {
                    $assunto = "Troca do pedido nº " . $numero . " aprovada";
                } else if ($devolucao->isConcluida()) {
                    $assunto = $devolucao->getTipoDescricao() . " do pedido nº " . $numero . " avaliada";
                }
            }
            if ($devolucao !== null && $devolucao->isRecusada()) {
                $assunto = "Devolução do pedido nº " . $numero . " recusada";
            }
        }
        return $assunto . " - " . $nomeLoja;
    }

    /**
     * Monta o texto do e-mail do evento (saudação, corpo do evento e rodapé da loja).
     */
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
        if ($evento === ModelNotificacao::EVENTO_ESTORNADO) {
            $this->montarEstornado($texto, $pedido, $nomeLoja, $devolucao);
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

    /**
     * Texto do evento "pedido recebido": resumo do pedido e protocolo.
     */
    private function montarRecebido($texto, $pedido, $nomeLoja) {
        $texto->append("Recebemos o seu pedido nº " . (int) $pedido->getId() . " na " . $nomeLoja . ". Obrigado pela compra!"
            . self::QUEBRA . self::QUEBRA);
        $this->montarResumo($texto, $pedido);

        $texto->append("Pagamento: " . $pedido->getRecebimento() . self::QUEBRA);
        if ($pedido->getInstrucoes() !== null) {
            $texto->append($pedido->getInstrucoes() . self::QUEBRA);
        }
        // PIX automático: o e-mail leva só o link do pedido (o QR Code e o copia e cola ficam na página, nunca no e-mail).
        if ($pedido->isPixAutomatico()) {
            $texto->append("Para pagar, abra o pedido e use o QR Code ou o código PIX copia e cola:" . self::QUEBRA
                . URL_SITE . self::ROTA_PEDIDO . (int) $pedido->getId() . self::QUEBRA);
            $texto->append("Valor: " . Dinheiro::paraReais(Dinheiro::paraCentavos($pedido->getTotal())) . self::QUEBRA);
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
        // Cartão: o pagamento já foi enviado no checkout; o e-mail só leva o link para acompanhar (nada do cartão).
        if ($pedido->isCartao()) {
            $texto->append("O pagamento com cartão é confirmado pelo Mercado Pago; você recebe outro e-mail quando for aprovado."
                . " Acompanhe ou tente outro cartão em:" . self::QUEBRA . URL_SITE . self::ROTA_PEDIDO . (int) $pedido->getId()
                . self::QUEBRA . self::QUEBRA);
            return;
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
     * Estorno confirmado pelo Mercado Pago (E26): o valor devolvido e onde ele aparece (PIX na conta de origem, cartão na fatura).
     */
    private function montarEstornado($texto, $pedido, $nomeLoja, $devolucao = null) {
        if ($devolucao !== null && $devolucao->isPorItem()) {
            $texto->append("O valor de " . Dinheiro::paraReais($devolucao->getValorEstornadoCentavos()) . " dos itens devolvidos do seu pedido nº "
                . (int) $pedido->getId() . " na " . $nomeLoja . " (protocolo " . $devolucao->getProtocolo() . ") foi estornado." . self::QUEBRA);
            if ($pedido->isCartao()) {
                $texto->append("No cartão, o estorno aparece na fatura conforme o prazo do banco emissor." . self::QUEBRA . self::QUEBRA);
                return;
            }
            $texto->append("No PIX, o valor volta para a conta de onde o pagamento saiu." . self::QUEBRA . self::QUEBRA);
            return;
        }
        $texto->append("O valor de " . Dinheiro::paraReais(Dinheiro::paraCentavos($pedido->getTotal())) . " do seu pedido nº "
            . (int) $pedido->getId() . " na " . $nomeLoja . " foi estornado pelo Mercado Pago." . self::QUEBRA);
        if ($pedido->isCartao()) {
            $texto->append("No cartão, o estorno aparece na fatura conforme o prazo do banco emissor." . self::QUEBRA . self::QUEBRA);
            return;
        }
        $texto->append("No PIX, o valor volta para a conta de onde o pagamento saiu." . self::QUEBRA . self::QUEBRA);
    }

    /**
     * Devolução ou troca por item (E45), conforme a situação: recibo da solicitação (protocolo, tipo, motivo e itens), resultado da
     * avaliação (aceitos e valor a devolver) ou troca aprovada (número do pedido de troca e quem paga o frete).
     */
    private function montarSolicitacao($texto, $pedido, $nomeLoja, $devolucao) {
        $numero = (int) $pedido->getId();
        $tipo = mb_strtolower($devolucao->getTipoDescricao());
        if ((int) $devolucao->getSituacao() === ModelDevolucao::SITUACAO_TROCADA) {
            $texto->append("A troca do seu pedido nº " . $numero . " na " . $nomeLoja . " (protocolo " . $devolucao->getProtocolo() . ") foi aprovada."
                . self::QUEBRA . "Criamos o pedido de troca nº " . (int) $devolucao->getIdTroca() . ", sem cobrança pelo produto. Você será avisado quando ele for enviado." . self::QUEBRA);
            if ((int) $devolucao->getCategoria() === ModelDevolucao::CATEGORIA_DEFEITO) {
                $texto->append("O frete da troca é por conta da loja." . self::QUEBRA . self::QUEBRA);
                return;
            }
            $texto->append("O frete da troca é por conta do cliente: a loja entra em contato para combinar a cobrança." . self::QUEBRA . self::QUEBRA);
            return;
        }
        if ($devolucao->isConcluida()) {
            $texto->append("A loja " . $nomeLoja . " avaliou a sua solicitação de " . $tipo . " (protocolo " . $devolucao->getProtocolo()
                . ") do pedido nº " . $numero . "." . self::QUEBRA);
            $texto->append("Unidades aceitas: " . $devolucao->getAceitasTotal() . self::QUEBRA);
            if (!$devolucao->isTroca()) {
                $texto->append("Valor a devolver: " . Dinheiro::paraReais($devolucao->getValorEstornarCentavos())
                    . ". Você recebe outro e-mail quando o estorno for feito." . self::QUEBRA);
            } else if ($devolucao->getAceitasTotal() > 0) {
                $texto->append("A loja vai criar o pedido de troca e avisar você." . self::QUEBRA);
            }
            $texto->append(self::QUEBRA);
            return;
        }
        $texto->append("Recebemos a sua solicitação de " . $tipo . " do pedido nº " . $numero . " na " . $nomeLoja . " (motivo: "
            . mb_strtolower($devolucao->getCategoriaDescricao()) . ")." . self::QUEBRA . self::QUEBRA);
        $texto->append("Protocolo: " . $devolucao->getProtocolo() . self::QUEBRA);
        $texto->append("Data e hora: " . DateUtils::paraExibicao($devolucao->getCriadoEm()) . self::QUEBRA);
        if ($devolucao->getMotivo() !== null) {
            $texto->append("Descrição: " . $devolucao->getMotivo() . self::QUEBRA);
        }
        $texto->append("Itens:" . self::QUEBRA);
        foreach ($devolucao->getSolicitacoes() as $solicitacao) {
            $linha = "- " . (int) $solicitacao->getQuantidade() . " x " . $solicitacao->getProduto() . " (" . $solicitacao->getCor() . ", " . $solicitacao->getTamanho() . ")";
            if ($solicitacao->getIdVariacao() !== null) {
                $linha .= " por " . $solicitacao->getCorDesejada() . ", " . $solicitacao->getTamanhoDesejado();
            }
            $texto->append($linha . self::QUEBRA);
        }
        $texto->append(self::QUEBRA . "Próximos passos: a loja analisa a solicitação e combina com você o envio dos itens. A peça da troca só é separada"
            . " depois da aprovação. Depois de receber e conferir os itens, a loja devolve o valor dos itens aceitos (devolução) ou envia a troca." . self::QUEBRA);
        $texto->append("Guarde este protocolo: ele é o seu comprovante." . self::QUEBRA . self::QUEBRA);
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
        if (!$devolucao->isRecusada() && $devolucao->isPorItem()) {
            $this->montarSolicitacao($texto, $pedido, $nomeLoja, $devolucao);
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

    /**
     * Texto do evento "pedido enviado" (ou pronto para retirada), com o rastreio.
     */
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
     * Itens (nome, cor, tamanho, quantidade e preço), totais com desconto, cupom (E52) e frete, e a entrega ou retirada.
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
        if (Dinheiro::paraCentavos($pedido->getPromocaoDesconto()) > 0) {
            $texto->append("Promoção " . $pedido->getPromocaoNome() . ": -" . Dinheiro::paraReais(Dinheiro::paraCentavos($pedido->getPromocaoDesconto())) . self::QUEBRA);
        }
        if (Dinheiro::paraCentavos($pedido->getCupomDesconto()) > 0) {
            $texto->append("Cupom " . $pedido->getCupom() . ": -" . Dinheiro::paraReais(Dinheiro::paraCentavos($pedido->getCupomDesconto())) . self::QUEBRA);
        }
        if (Dinheiro::paraCentavos($pedido->getDescontoPagamento()) > 0) {
            $texto->append("Desconto do pagamento (" . $pedido->getRecebimento() . "): -" . Dinheiro::paraReais(Dinheiro::paraCentavos($pedido->getDescontoPagamento())) . self::QUEBRA);
        }
        if ($pedido->isCupomFrete()) {
            $texto->append("Frete: grátis (cupom " . $pedido->getCupom() . ")" . self::QUEBRA);
        } else if ($pedido->isPromocaoFrete()) {
            $texto->append("Frete: grátis (promoção)" . self::QUEBRA);
        } else {
            $texto->append("Frete: " . Dinheiro::paraReais(Dinheiro::paraCentavos($pedido->getFrete())) . self::QUEBRA);
        }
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
