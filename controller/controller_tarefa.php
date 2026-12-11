<?php

namespace Controller;

use Model\ModelFuncionalidade;
use Model\ModelNotificacao;
use Model\ModelTarefa;
use Persistencia\PersistenciaCampanha;
use Persistencia\PersistenciaCarrinho;
use Persistencia\PersistenciaFuncionalidade;
use Persistencia\PersistenciaInscricao;
use Persistencia\PersistenciaLoja;
use Persistencia\PersistenciaNotificacao;
use Persistencia\PersistenciaUsuario;
use Throwable;
use Utils\Conexao;
use Utils\Dinheiro;
use Utils\HttpStatus;
use Utils\Log;
use Utils\StringBuilder;

use const URL_SITE;

/**
 * E56: tarefas agendadas sem sessão, chamadas pelo cron da hospedagem (D28): POST /api/tarefas/processar com o cabeçalho
 * X-Tarefa-Segredo igual a TAREFA_SEGREDO do config.php (sem segredo configurado ou cabeçalho errado = 401 sem processar).
 * Cada tarefa tem o seu método (o painel e as campanhas reaproveitam): expira os pedidos vencidos, envia o carrinho abandonado e as campanhas em envio (E56, em lotes).
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class ControllerTarefa extends ControllerPadrao {

    const CABECALHO_SEGREDO = "X-Tarefa-Segredo";
    const LOTE_CARRINHO = 50;
    const LOTE_CAMPANHA = 100;
    const LOTE_REENVIO = 20;
    const MINUTOS_PARADA = 5;
    const SEGUNDOS_LIMITE_EXECUCAO = 120;
    const SEGUNDOS_ENVIO = 20;
    const ROTA_CARRINHO = "/carrinho";
    const QUEBRA = "\n";

    private $prazoEnvio = 0;

    /**
     * POST (cron, sem sessão nem CSRF): confere o segredo, roda as tarefas e responde com o resumo (só contagens).
     */
    public function processar() {
        if (!$this->isSegredoValido()) {
            $this->responderErro("Não autorizado.", HttpStatus::UNAUTHORIZED);
            return;
        }
        $tarefa = $this->executar();
        if ($tarefa === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($tarefa);
    }

    /**
     * POST (painel, só o Dono, CSRF): o mesmo processamento do cron, disparado à mão; responde o resumo (só contagens).
     */
    public function processarAgora() {
        $tarefa = $this->executar();
        if ($tarefa === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($tarefa);
    }

    /**
     * Roda todas as tarefas e devolve o resumo (null em erro geral). Reaproveitável pelo painel.
     */
    public function executar() {
        ignore_user_abort(true);
        set_time_limit(self::SEGUNDOS_LIMITE_EXECUCAO);
        $this->prazoEnvio = microtime(true) + self::SEGUNDOS_ENVIO;
        $tarefa = new ModelTarefa();
        try {
            $this->expirarPedidos($tarefa);
            // F03: carrinho abandonado e campanhas só rodam com a funcionalidade "campanhas" efetiva (depende da newsletter)
            $funcionalidade = new PersistenciaFuncionalidade();
            if ($funcionalidade->isAtiva(ModelFuncionalidade::CHAVE_CAMPANHAS)) {
                $this->enviarCarrinhosAbandonados($tarefa);
                $this->enviarCampanhas($tarefa);
                $this->reenviarParadas($tarefa);
            }
        } catch (Throwable $ex) {
            Log::erro("Erro ao processar as tarefas agendadas", $ex);
            return null;
        }
        return $tarefa;
    }

    /**
     * Expira os pedidos vencidos (como ao abrir o checkout) e envia os e-mails que isso gerou.
     */
    private function expirarPedidos($tarefa) {
        $controllerPedido = new ControllerPedido();
        $controllerPedido->expirarVencidos();
        $tarefa->setExpirados($controllerPedido->getTotalExpirados());
        $controllerPedido->enviarNotificacoes();
    }

    /**
     * Carrinho abandonado: um lote de clientes candidatos (consulta agregada); para cada um, numa transação com o usuário
     * travado, confere de novo e grava o e-mail; o envio é depois do commit.
     */
    private function enviarCarrinhosAbandonados($tarefa) {
        $persistencia = new PersistenciaUsuario();
        $candidatos = $persistencia->getComCarrinhoAbandonado(self::LOTE_CARRINHO);
        if ($candidatos === null) {
            $tarefa->somarFalha();
            return;
        }
        $controllerNotificacao = new ControllerNotificacao();
        foreach ($candidatos as $candidato) {
            if ($this->isEnvioEsgotado()) {
                return;
            }
            $notificacao = $this->registrarCarrinho((int) $candidato->getId());
            if ($notificacao === false) {
                $tarefa->somarFalha();
            } else if ($notificacao !== null) {
                $tarefa->somarCarrinhoRegistrado();
                if ($controllerNotificacao->enviar($notificacao) === true) {
                    $tarefa->somarCarrinhoEnviado();
                }
            }
        }
    }

    /**
     * Campanhas em envio (E56): da mais antiga para a mais nova, um lote por execução (LOTE_CAMPANHA no total). Cada lote registra as
     * notificações numa transação com a campanha travada; o envio é depois do commit.
     */
    private function enviarCampanhas($tarefa) {
        $persistencia = new PersistenciaCampanha();
        $campanhas = $persistencia->getEnviando();
        if ($campanhas === null) {
            $tarefa->somarFalha();
            return;
        }
        $restante = self::LOTE_CAMPANHA;
        $controllerNotificacao = new ControllerNotificacao();
        foreach ($campanhas as $campanha) {
            if ($restante < 1 || $this->isEnvioEsgotado()) {
                return;
            }
            $notificacoes = $this->registrarLoteCampanha((int) $campanha->getId(), $restante);
            if ($notificacoes === null) {
                $tarefa->somarFalha();
                continue;
            }
            $restante -= count($notificacoes);
            foreach ($notificacoes as $notificacao) {
                $tarefa->somarCampanhaRegistrada();
                // Tempo esgotado: o que sobrou fica pendente e é retomado por reenviarParadas nas próximas execuções.
                if ($this->isEnvioEsgotado()) {
                    continue;
                }
                if ($controllerNotificacao->enviar($notificacao) === true) {
                    $tarefa->somarCampanhaEnviada();
                }
            }
        }
    }

    /**
     * Retoma as notificações de carrinho e campanha PENDENTES sem tentativa (execução interrompida), em lote pequeno.
     * Quem cancelou a inscrição tem a notificação concluída como FALHA sem enviar; erro na conferência fica para a próxima execução.
     */
    private function reenviarParadas($tarefa) {
        $persistencia = new PersistenciaNotificacao();
        $paradas = $persistencia->getParadas(self::MINUTOS_PARADA, self::LOTE_REENVIO);
        if ($paradas === null) {
            $tarefa->somarFalha();
            return;
        }
        $controllerNotificacao = new ControllerNotificacao();
        foreach ($paradas as $notificacao) {
            if ($this->isEnvioEsgotado()) {
                return;
            }
            $ativo = $controllerNotificacao->isDestinatarioAtivo($notificacao);
            if ($ativo === null) {
                $tarefa->somarFalha();
                continue;
            }
            if (!$ativo) {
                $persistencia->concluir((int) $notificacao->getId(), false);
                continue;
            }
            if ($controllerNotificacao->enviar($notificacao) === true) {
                $tarefa->somarReenviado();
            }
        }
    }

    /** Diz se o tempo reservado para enviar nesta execução acabou. */
    private function isEnvioEsgotado() {
        return microtime(true) >= $this->prazoEnvio;
    }

    /**
     * Registra o próximo lote da campanha numa transação (campanha travada e relida; cancelada ou concluída não registra nada); sem destinatários conclui a campanha.
     * Devolve as notificações gravadas (pode ser vazia) ou null se deu erro.
     */
    private function registrarLoteCampanha($idCampanha, $limite) {
        if (!Conexao::iniciarTransacao()) {
            return null;
        }
        try {
            $persistencia = new PersistenciaCampanha();
            $campanha = $persistencia->bloquear($idCampanha);
            if ($campanha === null || !$campanha->isEnviando()) {
                Conexao::desfazerTransacao();
                if ($campanha === null && $persistencia->isErro()) {
                    return null;
                }
                return [];
            }
            $persistenciaInscricao = new PersistenciaInscricao();
            $destinatarios = $persistenciaInscricao->getDestinatarios($campanha->getSegmento(), $idCampanha, $limite);
            if ($destinatarios === null) {
                Conexao::desfazerTransacao();
                return null;
            }
            $persistenciaLoja = new PersistenciaLoja();
            $nomeLoja = $persistenciaLoja->getPublicaOuPadrao()->getNome();
            $controllerNotificacao = new ControllerNotificacao();
            $notificacoes = [];
            foreach ($destinatarios as $inscricao) {
                $notificacao = $controllerNotificacao->registrarCampanha($campanha, $inscricao, $nomeLoja);
                if ($notificacao === null) {
                    Conexao::desfazerTransacao();
                    return null;
                }
                if ($notificacao !== false) {
                    $notificacoes[] = $notificacao;
                }
            }
            if ($persistencia->atualizarDestinatarios($idCampanha) === null) {
                Conexao::desfazerTransacao();
                return null;
            }
            // Veio menos que o pedido: o segmento acabou.
            if (count($destinatarios) < $limite && $persistencia->concluir($idCampanha) === null) {
                Conexao::desfazerTransacao();
                return null;
            }
            if (!Conexao::confirmarTransacao()) {
                Conexao::desfazerTransacao();
                return null;
            }
            return $notificacoes;
        } catch (Throwable $ex) {
            Conexao::desfazerTransacao();
            Log::erro("Erro ao registrar o lote da campanha", $ex);
            return null;
        }
    }

    /**
     * Grava o e-mail do carrinho do cliente numa transação (usuário travado, condições conferidas de novo). Devolve a
     * notificação, null se já não vale (outra execução enviou, carrinho mudou, sem item disponível) ou false se deu erro.
     */
    private function registrarCarrinho($idUsuario) {
        if (!Conexao::iniciarTransacao()) {
            return false;
        }
        try {
            $persistenciaUsuario = new PersistenciaUsuario();
            if ($persistenciaUsuario->bloquearPorId($idUsuario) === null) {
                Conexao::desfazerTransacao();
                return null;
            }
            $atuais = $persistenciaUsuario->getComCarrinhoAbandonado(1, $idUsuario);
            if ($atuais === null) {
                Conexao::desfazerTransacao();
                return false;
            }
            if (empty($atuais)) {
                Conexao::desfazerTransacao();
                return null;
            }
            $usuario = $atuais[0];
            $persistenciaCarrinho = new PersistenciaCarrinho();
            $itens = $persistenciaCarrinho->carregarRelacionamentos($persistenciaCarrinho->getByDono($idUsuario));
            $persistenciaInscricao = new PersistenciaInscricao();
            $inscricao = $persistenciaInscricao->getByEmail($usuario->getEmail());
            if ($itens === null || $inscricao === null || !$inscricao->isConfirmada() || $inscricao->getLinkDescadastro() === null) {
                Conexao::desfazerTransacao();
                return false;
            }
            $disponiveis = [];
            foreach ($itens as $item) {
                if ($item->isDisponivel()) {
                    $disponiveis[] = $item;
                }
            }
            if (empty($disponiveis)) {
                Conexao::desfazerTransacao();
                return null;
            }
            $notificacao = $this->montarCarrinho($usuario, $disponiveis, $inscricao);
            $persistenciaNotificacao = new PersistenciaNotificacao();
            if ($persistenciaNotificacao->insere($notificacao) === null || !Conexao::confirmarTransacao()) {
                Conexao::desfazerTransacao();
                return false;
            }
            return $notificacao;
        } catch (Throwable $ex) {
            Conexao::desfazerTransacao();
            Log::erro("Erro ao registrar o e-mail do carrinho abandonado", $ex);
            return false;
        }
    }

    /** Monta a notificação de carrinho abandonado: itens, link para retomar e link de descadastro. */
    private function montarCarrinho($usuario, $itens, $inscricao) {
        $persistenciaLoja = new PersistenciaLoja();
        $nomeLoja = $persistenciaLoja->getPublicaOuPadrao()->getNome();
        $partes = explode(" ", trim((string) $usuario->getNome()));
        $texto = StringBuilder::newInstance();
        $texto->append("Olá, " . $partes[0] . "!" . self::QUEBRA . self::QUEBRA);
        $texto->append("Você deixou estes itens no carrinho da " . $nomeLoja . ":" . self::QUEBRA . self::QUEBRA);
        foreach ($itens as $item) {
            $variacao = $item->getVariacao();
            $texto->append("- " . $item->getProduto()->getNome() . " | Cor: " . $variacao->getCor()->getNome() . " | Tamanho: "
                . $variacao->getTamanho()->getNome() . " | Quantidade: " . (int) $item->getQuantidade() . " | R$ "
                . number_format(Dinheiro::paraDecimal($item->getPrecoCentavos()), 2, ",", ".") . self::QUEBRA);
        }
        $texto->append(self::QUEBRA . "Preço e estoque podem mudar: quem finalizar primeiro garante a peça." . self::QUEBRA . self::QUEBRA);
        $texto->append("Retome sua compra:" . self::QUEBRA . URL_SITE . self::ROTA_CARRINHO . self::QUEBRA . self::QUEBRA);
        $texto->append("Você recebe este e-mail porque aceitou receber novidades da " . $nomeLoja . ". Para não receber mais:"
            . self::QUEBRA . $inscricao->getLinkDescadastro() . self::QUEBRA);

        $notificacao = new ModelNotificacao();
        $notificacao->setIdPedido(null);
        $notificacao->setEvento(ModelNotificacao::EVENTO_CARRINHO);
        $notificacao->setEmail($usuario->getEmail());
        $notificacao->setAssunto(mb_substr("Você esqueceu itens no carrinho - " . $nomeLoja, 0, ModelNotificacao::TAMANHO_ASSUNTO));
        $notificacao->setMensagem($texto->toString());
        return $notificacao;
    }

    /** Confere o segredo da tarefa no cabeçalho, em tempo constante; sem segredo configurado recusa. */
    private function isSegredoValido() {
        if (!defined("TAREFA_SEGREDO") || !is_string(TAREFA_SEGREDO) || TAREFA_SEGREDO === "") {
            return false;
        }
        $enviado = $this->getRequest()->getHeader(self::CABECALHO_SEGREDO);
        if (!is_string($enviado) || $enviado === "") {
            return false;
        }
        return hash_equals(TAREFA_SEGREDO, $enviado);
    }

}
