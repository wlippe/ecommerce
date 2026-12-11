<?php

namespace Controller;

use Model\ModelAuditoria;
use Model\ModelInscricao;
use Model\ModelLogin;
use Persistencia\PersistenciaInscricao;
use Persistencia\PersistenciaLogin;
use Persistencia\PersistenciaLoja;
use Persistencia\PersistenciaUsuario;
use Utils\Ambiente;
use Utils\Csv;
use Utils\HttpStatus;
use Utils\Mail;
use Utils\Validate;

use const URL_SITE;

/**
 * Newsletter (E55; funcionalidade isolada: para desligar, tire o bloco "E55" do web.php). Parte 1: inscrição com consentimento
 * e confirmação pelo link do e-mail (dupla confirmação). A resposta da inscrição é sempre a mesma, exista ou não o e-mail,
 * para não revelar quem está inscrito. Sem auditoria.
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class ControllerInscricao extends ControllerPadrao {

    const ROTA_CONFIRMAR = "/newsletter/confirmar";
    const ROTA_DESCADASTRAR = "/newsletter/descadastrar";
    const ASSUNTO_CONFIRMACAO = "Confirme sua inscrição";
    const ASSUNTO_BOAS_VINDAS = "Inscrição confirmada";
    const LIMITE_CSV = 50000;
    const MENSAGEM_LIMITE_CSV = "Há mais de 50.000 inscritos neste filtro. Filtre por situação ou busca para exportar.";
    const COLUNAS_CSV = ["E-mail", "Situação", "Origem", "Cliente", "Consentimento", "IP do consentimento", "Confirmado em", "Descadastrado em"];

    /**
     * POST: email, aceite (1) e origem (1 rodapé ou 2 conta); sempre 204 com dados válidos. E-mail novo ou descadastrado vira pendente com novo link (um a cada 5 min).
     * Confirmada não muda; acima do limite por IP ou com erro no banco, só não faz nada.
     */
    public function inscrever() {
        $email = $this->getEmail("email");
        $aceite = $this->getInteiro("aceite");
        $origem = $this->getInteiro("origem");

        $validate = new Validate();
        $validate->required("email", $email)->email("email", $email)->max("email", $email, ModelLogin::TAMANHO_EMAIL);
        if ($aceite !== 1) {
            $validate->addError("aceite", "Aceite receber e-mails de novidades e promoções para se inscrever.");
        }
        if (!ModelInscricao::isOrigemValida($origem)) {
            $validate->addError("origem", "Origem inválida.");
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $tentativa = $this->registrarTentativa($email, ModelLogin::TIPO_NEWSLETTER);
        if ($tentativa === null || $this->isNewsletterBloqueada($tentativa)) {
            $this->responderSemConteudo();
            return;
        }

        $token = $this->gravar($email, $origem);
        $this->responderSemConteudo();
        if ($token !== null) {
            Ambiente::encerrarResposta();
            $this->enviarConfirmacao($email, $token);
        }
    }

    /**
     * POST da tela aberta pelo link do e-mail (campo token), sem login: o botão evita que leitores de link confirmem sozinhos.
     * Token válido de inscrição pendente e dentro de 7 dias confirma e troca o validador; inválido, vencido ou já usado = ?erro=link.
     */
    public function confirmar() {
        $persistencia = new PersistenciaInscricao();
        $inscricao = $persistencia->getPendentePorToken($this->getTexto("token"));
        if ($inscricao === null && $persistencia->isErro()) {
            $this->redirecionar(self::ROTA_CONFIRMAR . "?erro=interno");
            return;
        }
        if ($inscricao === null) {
            $this->redirecionar(self::ROTA_CONFIRMAR . "?erro=link");
            return;
        }
        $lido = $inscricao->getValidador();
        $inscricao->renovarToken();
        $descadastro = ModelInscricao::gerarDescadastro();
        $linhas = $persistencia->confirmar($inscricao->getId(), $lido, $inscricao->getValidador(), $descadastro);
        if ($linhas === null) {
            $this->redirecionar(self::ROTA_CONFIRMAR . "?erro=interno");
            return;
        }
        if ($linhas === 0) {
            $this->redirecionar(self::ROTA_CONFIRMAR . "?erro=link");
            return;
        }
        $this->redirecionar(self::ROTA_CONFIRMAR . "?confirmado=1");
        Ambiente::encerrarResposta();
        $inscricao->setDescadastro($descadastro);
        $this->enviarBoasVindas($inscricao);
    }

    /**
     * POST do botão da tela aberta pelo link de qualquer e-mail da newsletter (token): descadastra na hora, de forma idempotente.
     * Token inexistente ou malformado = ?erro=link.
     */
    public function descadastrar() {
        $persistencia = new PersistenciaInscricao();
        $inscricao = $persistencia->getByDescadastro($this->getTexto("token"));
        if ($inscricao === null && $persistencia->isErro()) {
            $this->redirecionar(self::ROTA_DESCADASTRAR . "?erro=interno");
            return;
        }
        if ($inscricao === null) {
            $this->redirecionar(self::ROTA_DESCADASTRAR . "?erro=link");
            return;
        }
        if ($persistencia->descadastrar($inscricao->getId()) === null) {
            $this->redirecionar(self::ROTA_DESCADASTRAR . "?erro=interno");
            return;
        }
        $this->redirecionar(self::ROTA_DESCADASTRAR . "?descadastrado=1");
    }

    /**
     * GET (cliente logado): a situação da inscrição do e-mail da conta, {situacao: nao | pendente | inscrito, desde}. Nunca o token.
     */
    public function situacao() {
        $usuario = self::getUsuarioLogado();
        $persistencia = new PersistenciaInscricao();
        $inscricao = $persistencia->getByEmail($usuario->getEmail());
        if ($inscricao === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($inscricao === null) {
            $inscricao = new ModelInscricao();
            $inscricao->setSituacao(ModelInscricao::SITUACAO_DESCADASTRADA);
        }
        $inscricao->setConta(true);
        $this->responderSucesso($inscricao);
    }

    /**
     * POST (cliente logado): ativo sim/não. Ativar exige e-mail da conta confirmado (403) e vai direto a confirmada, com boas-vindas depois da resposta.
     * Desativar descadastra a inscrição pendente ou confirmada; responde a situação nova.
     */
    public function preferencia() {
        $ativo = $this->getBooleano("ativo");
        if ($ativo === null) {
            $validate = new Validate();
            $validate->addError("ativo", "Informe se deseja receber os e-mails.");
            $this->responderErroValidacao($validate);
            return;
        }
        $usuario = self::getUsuarioLogado();
        $email = $usuario->getEmail();
        $persistencia = new PersistenciaInscricao();
        $boasVindas = null;

        if ($ativo) {
            if (!$usuario->isVerificado()) {
                $this->responderErro("Confirme seu e-mail para receber as novidades.", HttpStatus::FORBIDDEN);
                return;
            }
            $existente = $persistencia->getByEmail($email);
            if ($existente === null && $persistencia->isErro()) {
                $this->responderErroInterno();
                return;
            }
            if ($existente === null || !$existente->isConfirmada()) {
                $boasVindas = $this->confirmarDaConta($persistencia, $existente, $usuario);
                if ($boasVindas === null) {
                    $this->responderErroInterno();
                    return;
                }
                if ($boasVindas === false) {
                    $boasVindas = null;
                }
            }
        } else if ($persistencia->descadastrarPorEmail($email) === null) {
            $this->responderErroInterno();
            return;
        }

        $inscricao = $persistencia->getByEmail($email);
        if ($inscricao === null) {
            if ($persistencia->isErro()) {
                $this->responderErroInterno();
                return;
            }
            $inscricao = new ModelInscricao();
            $inscricao->setSituacao(ModelInscricao::SITUACAO_DESCADASTRADA);
        }
        $inscricao->setConta(true);
        $this->responderSucesso($inscricao);
        if ($boasVindas !== null) {
            Ambiente::encerrarResposta();
            $this->enviarBoasVindas($boasVindas);
        }
    }

    /**
     * Grava a inscrição confirmada da conta (nova ou a existente pendente/descadastrada). Devolve a inscrição para o e-mail de
     * boas-vindas, false se outra requisição já confirmou (nada a enviar) ou null se deu erro.
     */
    private function confirmarDaConta($persistencia, $existente, $usuario) {
        $novo = $existente;
        if ($novo === null) {
            $novo = new ModelInscricao();
            $novo->setEmail($usuario->getEmail());
        }
        $novo->setIdUsuario((int) $usuario->getId());
        $novo->setIp($this->getRequest()->getIp());
        $novo->setDescadastro(ModelInscricao::gerarDescadastro());
        if ($existente === null) {
            $novo->gerarTokenPublico();
            if ($persistencia->inscreverConta($novo) !== null) {
                return $novo;
            }
            if (!$persistencia->isDuplicada()) {
                return null;
            }
            // Outra requisição inscreveu o mesmo e-mail agora: segue pelo caminho da inscrição existente.
            $novo = $persistencia->getByEmail($usuario->getEmail());
            if ($novo === null) {
                return null;
            }
            if ($novo->isConfirmada()) {
                return false;
            }
            $novo->setIdUsuario((int) $usuario->getId());
            $novo->setIp($this->getRequest()->getIp());
            $novo->setDescadastro(ModelInscricao::gerarDescadastro());
        }
        $novo->renovarToken();
        $linhas = $persistencia->confirmarConta($novo);
        if ($linhas === null) {
            return null;
        }
        if ($linhas === 0) {
            return false;
        }
        return $novo;
    }

    /**
     * Cria ou renova a inscrição do e-mail e devolve o token do link de confirmação, ou null se não há e-mail a enviar
     * (confirmada, pedido recente ou erro, que vai para o Log).
     */
    private function gravar($email, $origem) {
        $persistencia = new PersistenciaInscricao();
        $existente = $persistencia->getByEmail($email);
        if ($existente === null && $persistencia->isErro()) {
            return null;
        }
        $idUsuario = $this->getIdUsuarioDoEmail($email);
        if ($idUsuario === false) {
            return null;
        }

        if ($existente === null) {
            $inscricao = new ModelInscricao();
            $inscricao->setEmail($email);
            $inscricao->setIdUsuario($idUsuario);
            $inscricao->setOrigem($origem);
            $inscricao->setConsentidoEm(date("Y-m-d H:i:s"));
            $inscricao->setIp($this->getRequest()->getIp());
            $token = $inscricao->gerarTokenPublico();
            if ($persistencia->insere($inscricao) !== null) {
                return $token;
            }
            if (!$persistencia->isDuplicidade()) {
                return null;
            }
            // Outra requisição inscreveu o mesmo e-mail agora: segue como e-mail que já existe.
            $existente = $persistencia->getByEmail($email);
            if ($existente === null) {
                return null;
            }
        }

        if ($existente->isConfirmada()) {
            return null;
        }
        $existente->setIdUsuario($idUsuario);
        $existente->setOrigem($origem);
        $existente->setIp($this->getRequest()->getIp());
        $token = $existente->renovarToken();
        if ($persistencia->renovar($existente) !== 1) {
            return null;
        }
        return $token;
    }

    /**
     * Id do cliente dono do e-mail, null se é visitante, ou false se deu erro ao buscar.
     */
    private function getIdUsuarioDoEmail($email) {
        $persistencia = new PersistenciaUsuario();
        $usuario = $persistencia->getByEmail($email);
        if ($usuario === null && $persistencia->isErro()) {
            return false;
        }
        if ($usuario === null || !$usuario->isCliente()) {
            return null;
        }
        return (int) $usuario->getId();
    }

    /**
     * Confere se o IP passou do limite de pedidos de inscrição na janela; erro no banco bloqueia.
     */
    private function isNewsletterBloqueada($tentativa) {
        $persistencia = new PersistenciaLogin();
        return ModelLogin::isNewsletterBloqueada($persistencia->contarRecentesPorIpTipo($tentativa->getIp(), ModelLogin::TIPO_NEWSLETTER));
    }

    /**
     * E-mail de confirmação em texto puro; falha só vai para o Log (o Mail não grava o endereço).
     */
    private function enviarConfirmacao($email, $token) {
        $persistenciaLoja = new PersistenciaLoja();
        $loja = $persistenciaLoja->getAtualOuPadrao();
        $link = URL_SITE . ModelInscricao::ROTA_CONFIRMAR . $token;
        $mail = new Mail();
        $mail->setPara($email);
        $mail->setAssunto(self::ASSUNTO_CONFIRMACAO);
        $mail->setMensagem("Olá!\n\n"
            . "Alguém pediu para receber e-mails de novidades e promoções da " . $loja->getNome() . " com este endereço.\n\n"
            . "Para confirmar a inscrição, acesse o link abaixo em até " . ModelInscricao::DIAS_CONFIRMACAO . " dias:\n\n"
            . "$link\n\n"
            . "Se não foi você, ignore este e-mail: ninguém é inscrito sem esta confirmação.\n");
        $mail->enviar();
    }

    /**
     * E-mail de boas-vindas em texto puro, com o link de descadastro; falha só vai para o Log (o Mail não grava o endereço).
     */
    private function enviarBoasVindas($inscricao) {
        $persistenciaLoja = new PersistenciaLoja();
        $loja = $persistenciaLoja->getAtualOuPadrao();
        $mail = new Mail();
        $mail->setPara($inscricao->getEmail());
        $mail->setAssunto(self::ASSUNTO_BOAS_VINDAS);
        $mail->setMensagem("Olá!\n\n"
            . "Sua inscrição está confirmada: você vai receber as novidades e promoções da " . $loja->getNome() . ".\n\n"
            . "Para cancelar quando quiser, acesse:\n\n"
            . $inscricao->getLinkDescadastro() . "\n");
        $mail->enviar();
    }

    // Painel (Dono, E55 parte 4): lista, resumo, CSV e descadastro manual. Nada daqui sai pelas rotas públicas.

    /**
     * GET (painel): inscritos paginados no servidor (busca no e-mail, filtro situacao 1 a 3, ordem de PersistenciaInscricao::ORDENS,
     * padrão da mais nova); nunca leva token nem IP.
     */
    public function listarPainel() {
        $pagina = $this->lerPagina(PersistenciaInscricao::ORDENS);
        if ($pagina === null) {
            return;
        }
        $situacao = $this->lerSituacao();
        if ($situacao === false) {
            return;
        }
        $persistencia = new PersistenciaInscricao();
        $persistencia->filtrar($situacao, $pagina->getBusca());
        $inscricoes = $persistencia->getPagina($pagina);
        if ($inscricoes === null) {
            $this->responderErroInterno();
            return;
        }
        foreach ($inscricoes as $inscricao) {
            $inscricao->setPainel(true);
        }
        $this->responderPagina($inscricoes, $pagina);
    }

    /**
     * GET (painel): quantos inscritos há confirmados, pendentes e descadastrados (cartões da tela), numa consulta só.
     */
    public function resumoPainel() {
        $persistencia = new PersistenciaInscricao();
        $grupos = $persistencia->getResumo();
        if ($grupos === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($grupos);
    }

    /**
     * GET (painel): CSV com os mesmos filtros e a mesma ordem da lista, sem paginar. Acima de LIMITE_CSV responde 422 pedindo
     * filtro. A exportação fica na auditoria (só os filtros usados); se a auditoria falhar, nada é enviado.
     */
    public function exportarCsv() {
        $pagina = $this->lerPagina(PersistenciaInscricao::ORDENS);
        if ($pagina === null) {
            return;
        }
        $situacao = $this->lerSituacao();
        if ($situacao === false) {
            return;
        }
        $persistencia = new PersistenciaInscricao();
        $persistencia->filtrar($situacao, $pagina->getBusca());
        $total = $persistencia->contarFiltradas();
        if ($total === null) {
            $this->responderErroInterno();
            return;
        }
        if ($total > self::LIMITE_CSV) {
            $this->responderErro(self::MENSAGEM_LIMITE_CSV, HttpStatus::UNPROCESSABLE_ENTITY);
            return;
        }
        $inscricoes = $persistencia->getFiltradas($pagina);
        if ($inscricoes === null) {
            $this->responderErroInterno();
            return;
        }
        $recorte = ModelInscricao::getRecorteExportacao($situacao, $pagina->getBusca(), count($inscricoes));
        if (!$this->auditar(ModelAuditoria::NEWSLETTER_EXPORTAR, ModelAuditoria::ENTIDADE_INSCRICAO, null, null, $recorte)) {
            $this->responderErroInterno();
            return;
        }
        $csv = new Csv();
        $csv->adicionarLinha(self::COLUNAS_CSV);
        foreach ($inscricoes as $inscricao) {
            $csv->adicionarLinha([
                $inscricao->getEmail(),
                $inscricao->getSituacaoDescricao(),
                $inscricao->getOrigemDescricao(),
                $inscricao->getCliente(),
                Csv::formatarDataHora($inscricao->getConsentidoEm()),
                $inscricao->getIp(),
                Csv::formatarDataHora($inscricao->getConfirmadoEm()),
                Csv::formatarDataHora($inscricao->getDescadastradoEm())
            ]);
        }
        $csv->enviar("newsletter-" . date("Ymd-Hi") . ".csv");
    }

    /**
     * POST (painel): id. Descadastra a inscrição pendente ou confirmada, para quando o titular pede o cancelamento por outro canal.
     * Inexistente = 404; já descadastrada = 422. Audita só a situação, na mesma transação. Responde a linha atualizada.
     */
    public function descadastrarPainel() {
        $id = $this->getInteiro("id");
        $persistencia = new PersistenciaInscricao();
        $antes = null;
        $descadastrada = false;
        $gravou = false;
        if ($id !== null && $id > 0) {
            $gravou = $this->emTransacao(function () use ($persistencia, $id, &$antes, &$descadastrada) {
                $inscricao = $persistencia->bloquear($id);
                if ($inscricao === null) {
                    return false;
                }
                $antes = $inscricao->getRecorteAuditoria();
                if ($inscricao->isDescadastrada()) {
                    $descadastrada = true;
                    return false;
                }
                if ($persistencia->descadastrarPorId($id) !== 1) {
                    return false;
                }
                $depois = ["situacao" => "descadastrada"];
                return $this->auditar(ModelAuditoria::NEWSLETTER_DESCADASTRAR, ModelAuditoria::ENTIDADE_INSCRICAO, $id, $antes, $depois);
            });
        }
        if ($descadastrada) {
            $this->responderErro("Esta inscrição já está descadastrada.", HttpStatus::UNPROCESSABLE_ENTITY);
            return;
        }
        if (!$gravou) {
            if ($antes === null && !$persistencia->isErro()) {
                $this->responderNaoEncontrado("Inscrição não encontrada.");
                return;
            }
            $this->responderErroInterno();
            return;
        }
        $inscricao = $persistencia->getPainelPorId($id);
        if ($inscricao === null) {
            $this->responderErroInterno();
            return;
        }
        $inscricao->setPainel(true);
        $this->responderSucesso($inscricao);
    }

    /**
     * Filtro situacao da query string: null sem filtro, 1 a 3, ou false (já respondeu 422) se for outro valor.
     */
    private function lerSituacao() {
        $texto = $this->getQueryTexto("situacao");
        if ($texto === null) {
            return null;
        }
        $situacao = $this->getQueryInteiro("situacao");
        $validas = [ModelInscricao::SITUACAO_PENDENTE, ModelInscricao::SITUACAO_CONFIRMADA, ModelInscricao::SITUACAO_DESCADASTRADA];
        if ($situacao === null || !in_array($situacao, $validas, true)) {
            $this->responderErro("Situação inválida.", HttpStatus::UNPROCESSABLE_ENTITY);
            return false;
        }
        return $situacao;
    }

}
