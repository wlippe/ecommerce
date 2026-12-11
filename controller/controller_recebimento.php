<?php

namespace Controller;

use Model\ModelAuditoria;
use Model\ModelFuncionalidade;
use Model\ModelPagamento;
use Model\ModelRecebimento;
use Persistencia\PersistenciaConta;
use Persistencia\PersistenciaFuncionalidade;
use Persistencia\PersistenciaPagamento;
use Persistencia\PersistenciaRecebimento;
use Utils\Dinheiro;
use Utils\HttpStatus;
use Utils\MercadoPago;
use Utils\Validate;

/**
 * Meios de pagamento do checkout: a lista pública só com os disponíveis (id, tipo e nome) e o CRUD do painel. O PIX
 * manual só pode ser ativado com uma conta bancária ativa; o PIX automático, só com o Mercado Pago configurado (e sem conta);
 * o cartão (E25), só com o Access Token e a Public Key do Mercado Pago (e sem conta).
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ControllerRecebimento extends ControllerPadrao {

    const PARCELA_MINIMA_MAXIMA = 10000000;
    const MENSAGEM_ULTIMO = "A loja ficaria sem nenhum meio de pagamento utilizável no checkout. Ative outro meio de pagamento antes.";

    /**
     * GET público: os meios que o checkout pode oferecer agora (só id, tipo, nome, desconto e expiração; dados bancários só no pedido).
     * É a rota que o checkout chama ao abrir, então aqui expiram os pedidos vencidos, com os e-mails depois da resposta.
     */
    public function disponiveis() {
        $controllerPedido = new ControllerPedido();
        $controllerPedido->expirarVencidos();
        $persistencia = new PersistenciaRecebimento();
        $recebimentos = $persistencia->getDisponiveis();
        if ($recebimentos === null) {
            $this->responderErroInterno();
        } else {
            $disponiveis = [];
            $funcionalidade = new PersistenciaFuncionalidade();
            foreach ($recebimentos as $recebimento) {
                // F03: o meio cuja funcionalidade está desligada some do checkout
                if (!$funcionalidade->isPagamentoAtivo($recebimento->getTipo())) {
                    continue;
                }
                // O PIX automático e o cartão somem do checkout sem as credenciais do Mercado Pago.
                if ($recebimento->isPixAutomatico() && !MercadoPago::isConfigurado()) {
                    continue;
                }
                if ($recebimento->isCartao() && !MercadoPago::isCartaoConfigurado()) {
                    continue;
                }
                $recebimento->setResumido(true);
                $disponiveis[] = $recebimento;
            }
            $this->responderSucesso($disponiveis);
        }
        $controllerPedido->enviarNotificacoes();
    }

    /**
     * GET do painel: todos, inclusive os desativados; o meta diz se o Mercado Pago está configurado e o ambiente (nunca o token).
     */
    public function listar() {
        $persistencia = new PersistenciaRecebimento();
        $recebimentos = $persistencia->getAllModels();
        if ($recebimentos === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($recebimentos, HttpStatus::OK, new MercadoPago());
    }

    /**
     * GET do painel (E24): histórico de transações, paginado no servidor, com busca por pedido ou comprador e filtro situacao (1 a 6; outro = 422).
     * Nunca leva a idempotência, o copia e cola nem o id da order inteiro.
     */
    public function historico() {
        $situacao = $this->getQueryInteiro("situacao");
        if ($this->getQueryTexto("situacao") !== null && !isset(ModelPagamento::SITUACOES[$situacao])) {
            $this->responderErro("Situação inválida.", HttpStatus::UNPROCESSABLE_ENTITY);
            return;
        }
        $pagina = $this->lerPagina(PersistenciaPagamento::ORDENS);
        if ($pagina === null) {
            return;
        }
        $persistencia = new PersistenciaPagamento();
        $pagamentos = $persistencia->getPagina($situacao, $pagina);
        if ($pagamentos === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderPagina($pagamentos, $pagina);
    }

    /**
     * POST: id?, tipo (1 PIX manual, 2 PIX automático, 3 cartão), nome, instrucoes?, ordem, ativo, id_conta, expiracao, desconto, parcelas e parcela_minima.
     * Conta só no PIX manual (ativa para ativar); automático e cartão só ativam com o Mercado Pago configurado; limites de cada campo na validação.
     */
    public function salvar() {
        $id = $this->getInteiro("id");
        $persistencia = new PersistenciaRecebimento();
        $recebimento = new ModelRecebimento();
        if ($id !== null) {
            $recebimento = $persistencia->getById($id);
            if ($recebimento === null && $persistencia->isErro()) {
                $this->responderErroInterno();
                return;
            }
            if ($recebimento === null) {
                $this->responderNaoEncontrado("Meio de pagamento não encontrado.");
                return;
            }
        }

        $validate = new Validate();
        $tipo = $this->getInteiro("tipo");
        $nome = $this->getTexto("nome");
        $instrucoes = $this->getTexto("instrucoes");
        $ordem = $this->getInteiro("ordem");
        if ($ordem === null) {
            $ordem = 0;
        }
        $ativo = $this->getBooleano("ativo") === true;
        $idConta = $this->getInteiro("id_conta");
        if ($tipo === ModelRecebimento::TIPO_PIX_AUTOMATICO || $tipo === ModelRecebimento::TIPO_CARTAO) {
            $idConta = null;
        }
        $expiracao = $this->getInteiro("expiracao");
        if ($expiracao === null && $id !== null) {
            $expiracao = (int) $recebimento->getExpiracao();
        }
        if ($expiracao === null) {
            $expiracao = ModelRecebimento::EXPIRACAO_PIX_MANUAL;
            if ($tipo === ModelRecebimento::TIPO_PIX_AUTOMATICO) {
                $expiracao = ModelRecebimento::EXPIRACAO_PIX_AUTOMATICO;
            }
            if ($tipo === ModelRecebimento::TIPO_CARTAO) {
                $expiracao = ModelRecebimento::EXPIRACAO_CARTAO;
            }
        }
        $desconto = $this->lerCentesimos("desconto");
        $parcelas = $this->getInteiro("parcelas");
        if ($parcelas === null) {
            $parcelas = ModelRecebimento::PARCELAS_MINIMAS;
        }
        $parcelaMinima = $this->lerCentesimos("parcela_minima");

        if (!ModelRecebimento::isTipoValido($tipo)) {
            $validate->addError("tipo", "Escolha o tipo do meio de pagamento.");
        }
        $validate->required("nome", $nome)->max("nome", $nome, ModelRecebimento::TAMANHO_NOME);
        $validate->max("instrucoes", $instrucoes, ModelRecebimento::TAMANHO_INSTRUCOES);
        if ($ordem < 0 || $ordem > ModelRecebimento::ORDEM_MAXIMA) {
            $validate->addError("ordem", "Informe a ordem de 0 a " . ModelRecebimento::ORDEM_MAXIMA . ".");
        }

        $limites = ModelRecebimento::getLimitesExpiracao($tipo);
        if ($expiracao < $limites[0] || $expiracao > $limites[1]) {
            $validate->addError("expiracao", "Informe de " . $limites[0] . " a " . $limites[1] . " minutos.");
        }
        if ($desconto === null || $desconto < 0 || $desconto > ModelRecebimento::DESCONTO_MAXIMO * 100) {
            $validate->addError("desconto", "Informe o desconto de 0 a " . ModelRecebimento::DESCONTO_MAXIMO . "%, com até 2 casas.");
        }
        if ($parcelas < ModelRecebimento::PARCELAS_MINIMAS || $parcelas > ModelRecebimento::PARCELAS_MAXIMAS) {
            $validate->addError("parcelas", "Informe de " . ModelRecebimento::PARCELAS_MINIMAS . " a " . ModelRecebimento::PARCELAS_MAXIMAS . " parcelas.");
        }
        if ($parcelaMinima === null || $parcelaMinima < 0 || $parcelaMinima > self::PARCELA_MINIMA_MAXIMA) {
            $validate->addError("parcela_minima", "Informe um valor mínimo da parcela válido.");
        }

        $conta = null;
        if ($idConta !== null) {
            $persistenciaConta = new PersistenciaConta();
            $conta = $persistenciaConta->getById($idConta);
            if ($conta === null && $persistenciaConta->isErro()) {
                $this->responderErroInterno();
                return;
            }
            if ($conta === null) {
                $validate->addError("id_conta", "Escolha uma conta cadastrada.");
            }
        }
        if ($ativo && $tipo === ModelRecebimento::TIPO_PIX_MANUAL && ($conta === null || !$conta->isAtivo())) {
            $validate->addError("id_conta", "Para ativar o PIX, escolha uma conta bancária ativa.");
        }
        if ($ativo && $tipo === ModelRecebimento::TIPO_PIX_AUTOMATICO && !MercadoPago::isConfigurado()) {
            $validate->addError("ativo", "Configure o Mercado Pago no config.php antes de ativar o PIX automático.");
        }
        if ($ativo && $tipo === ModelRecebimento::TIPO_CARTAO && !MercadoPago::isCartaoConfigurado()) {
            $validate->addError("ativo", "Configure o Access Token e a Public Key do Mercado Pago no config.php antes de ativar o cartão.");
        }
        // F03: ativar um meio cuja funcionalidade está desligada é recusado
        $funcionalidade = new PersistenciaFuncionalidade();
        if ($ativo && ModelRecebimento::isTipoValido($tipo) && ($id === null || !$recebimento->isAtivo()) && !$funcionalidade->isPagamentoAtivo($tipo)) {
            $validate->addError("ativo", "Ligue a funcionalidade \"" . ModelFuncionalidade::NOMES[ModelFuncionalidade::getChavePagamento($tipo)] . "\" em Funcionalidades antes de ativar este meio.");
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $antes = $recebimento->getRecorteAuditoria();
        $recebimento->setTipo($tipo);
        $recebimento->setNome($nome);
        $recebimento->setInstrucoes($instrucoes);
        $recebimento->setOrdem($ordem);
        $recebimento->setIdConta($idConta);
        $recebimento->setExpiracao($expiracao);
        $recebimento->setDesconto(Dinheiro::paraTexto((int) $desconto));
        $recebimento->setParcelas($parcelas);
        $recebimento->setParcelaMinima(Dinheiro::paraTexto((int) $parcelaMinima));
        $recebimento->setAtivo(0);
        if ($ativo) {
            $recebimento->setAtivo(1);
        }

        $recusado = false;
        $gravou = $this->emTransacao(function () use ($persistencia, $recebimento, $id, $antes, $conta, &$recusado) {
            if ($id !== null) {
                $pode = $this->conferirUltimo($id, $recebimento, $conta);
                if ($pode === null) {
                    return false;
                }
                if (!$pode) {
                    $recusado = true;
                    return false;
                }
            }
            if ($id === null) {
                return $persistencia->insere($recebimento) !== null
                    && $this->auditar(ModelAuditoria::RECEBIMENTO_SALVAR, ModelAuditoria::ENTIDADE_RECEBIMENTO, $recebimento->getId(), null, $recebimento->getRecorteAuditoria());
            }
            return $persistencia->altera($recebimento)
                && $this->auditarAlteracao(ModelAuditoria::RECEBIMENTO_SALVAR, ModelAuditoria::ENTIDADE_RECEBIMENTO, $recebimento->getId(), $antes, $recebimento->getRecorteAuditoria());
        });
        if ($recusado) {
            $validate->addError("ativo", self::MENSAGEM_ULTIMO);
            $this->responderErroValidacao($validate);
            return;
        }
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        if ($id === null) {
            $this->responderCriado($recebimento);
            return;
        }
        $this->responderSucesso($recebimento);
    }

    /**
     * Proteção de venda (F03, na transação): trava as funcionalidades e confere que desativar, trocar ou remover o meio ($depois; null se removido) não deixa a loja sem meio utilizável.
     * Devolve true (pode), false (recusar) ou null (erro no banco).
     */
    private function conferirUltimo($idOriginal, $depois, $conta) {
        $funcionalidade = new PersistenciaFuncionalidade();
        $mapa = $funcionalidade->bloquearMapa();
        $persistencia = new PersistenciaRecebimento();
        $disponiveis = $persistencia->getDisponiveis();
        if ($mapa === null || $disponiveis === null) {
            return null;
        }
        $outros = 0;
        $eraUtilizavel = false;
        foreach ($disponiveis as $disponivel) {
            if (!$disponivel->isLigadoNoMapa($mapa)) {
                continue;
            }
            if ((int) $disponivel->getId() === (int) $idOriginal) {
                $eraUtilizavel = true;
            } else {
                $outros++;
            }
        }
        if ($outros > 0 || !$eraUtilizavel) {
            return true;
        }
        return $depois !== null && $depois->isDisponivel($conta) && $depois->isLigadoNoMapa($mapa);
    }

    /**
     * Lê um valor decimal da entrada em centésimos inteiros (10,5 vira 1050); ausente vale 0; null se inválido (mais de 2 casas).
     */
    private function lerCentesimos($campo) {
        $valor = $this->getDecimal($campo);
        if ($valor === null) {
            return 0;
        }
        $centesimos = (int) round($valor * 100);
        if (abs($valor * 100 - $centesimos) > 0.0001) {
            return null;
        }
        return $centesimos;
    }

    /**
     * POST: id. Os pedidos feitos com ele guardam a fotografia e ficam com o id NULL.
     */
    public function remover() {
        $id = $this->getInteiro("id");
        if ($id === null) {
            $validate = new Validate();
            $validate->addError("id", "Informe o meio de pagamento a excluir.");
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaRecebimento();
        $recebimento = $persistencia->getById($id);
        if ($recebimento === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($recebimento === null) {
            $this->responderNaoEncontrado("Meio de pagamento não encontrado.");
            return;
        }
        $antes = $recebimento->getRecorteAuditoria();
        $recusado = false;
        $gravou = $this->emTransacao(function () use ($persistencia, $recebimento, $antes, &$recusado) {
            $pode = $this->conferirUltimo($recebimento->getId(), null, null);
            if ($pode === null) {
                return false;
            }
            if (!$pode) {
                $recusado = true;
                return false;
            }
            return $persistencia->delete($recebimento)
                && $this->auditar(ModelAuditoria::RECEBIMENTO_REMOVER, ModelAuditoria::ENTIDADE_RECEBIMENTO, $recebimento->getId(), $antes, null);
        });
        if ($recusado) {
            $validate = new Validate();
            $validate->addError("id", self::MENSAGEM_ULTIMO);
            $this->responderErroValidacao($validate);
            return;
        }
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSemConteudo();
    }

}
