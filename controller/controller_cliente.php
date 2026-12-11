<?php

namespace Controller;

use Model\ModelAuditoria;
use Model\ModelExportacao;
use Model\ModelLogin;
use Model\ModelPedido;
use Model\ModelToken;
use Model\ModelUsuario;
use Persistencia\PersistenciaAviso;
use Persistencia\PersistenciaCarrinho;
use Persistencia\PersistenciaChamado;
use Persistencia\PersistenciaDuvida;
use Persistencia\PersistenciaMensagem;
use Persistencia\PersistenciaAvaliacao;
use Persistencia\PersistenciaEndereco;
use Persistencia\PersistenciaFavorito;
use Persistencia\PersistenciaInscricao;
use Persistencia\PersistenciaLoja;
use Persistencia\PersistenciaNotificacao;
use Persistencia\PersistenciaPedido;
use Persistencia\PersistenciaToken;
use Persistencia\PersistenciaUsuario;
use Utils\Ambiente;
use Utils\Cookie;
use Utils\Criptografia;
use Utils\DateUtils;
use Utils\HttpStatus;
use Utils\Json;
use Utils\Log;
use Utils\Mail;
use Utils\Sessao;
use Utils\Validate;

use const URL_SITE;

/**
 * Conta do cliente na loja: cadastro, login e logout (POST nativo, com redirecionamento), confirmação do e-mail e
 * usuário atual. O login reaproveita a conferência do ControllerLogin, aceitando só clientes.
 * @author Walter Felipe Bachmann
 * @since 08/11/2026
 */
class ControllerCliente extends ControllerLogin {

    const ROTA_ENTRAR = "/conta/entrar";
    const ROTA_CADASTRO = "/conta/cadastro";
    const ROTA_VERIFICAR = "/conta/verificar";
    const ROTA_CONFIRMAR_EMAIL = "/conta/confirmar-email";
    const ROTA_RECUPERAR = "/conta/recuperar-senha";
    const ROTA_INICIO = "/";
    const TAMANHO_VOLTAR = 300;
    // Destinos que o ?voltar= nunca aceita: painel, API e as próprias telas de acesso.
    const VOLTAR_PROIBIDOS = ["/admin", "/api", "/conta/entrar", "/conta/cadastro", "/conta/sair", "/conta/verificar", "/conta/confirmar-email", "/conta/recuperar-senha", "/conta/redefinir-senha"];
    const ERROS_CADASTRO = ["nome" => "nome", "email" => "email", "senha" => "senha", "confirmacao" => "senha"];
    const MENSAGEM_CLIENTE_NAO_ENCONTRADO = "Cliente não encontrado.";
    const ASSUNTO_VERIFICACAO = "Confirme seu e-mail";
    const ASSUNTO_CONTA_EXISTENTE = "Tentativa de cadastro com seu e-mail";
    const ASSUNTO_TROCA_EMAIL = "Confirme o novo e-mail da sua conta";
    const ASSUNTO_AVISO_TROCA_EMAIL = "Troca de e-mail da sua conta";
    const MENSAGEM_EXCLUSAO_EM_ABERTO = "Você tem pedido em andamento (aguardando pagamento, em separação, a caminho, com estorno ou devolução pendente). Conclua ou cancele antes de excluir a conta.";

    /**
     * GET: o cliente logado (sem senha, com "verificado").
     */
    public function atual() {
        $this->responderSucesso(self::getUsuarioLogado());
    }

    /**
     * POST do formulário de entrar (email, password, conectado e voltar): só clientes; administrador recebe o mesmo
     * "login incorreto". Com sucesso, volta para o caminho interno de ?voltar= (nunca painel ou API), senão para a vitrine.
     */
    public function autenticar() {
        $voltar = $this->getVoltar();
        $resultado = $this->entrar(ModelUsuario::TIPO_CLIENTE);
        if ($resultado === self::LOGIN_OK) {
            $controllerCarrinho = new ControllerCarrinho();
            $controllerCarrinho->unirCarrinhoDoCookie(Sessao::getIdUsuario());
            $destino = self::ROTA_INICIO;
            if ($voltar !== null) {
                $destino = $voltar;
            }
            $this->redirecionar($destino);
            return;
        }
        $erro = "1";
        if ($resultado === self::LOGIN_BLOQUEADO) {
            $erro = "bloqueado";
        }
        if ($resultado === self::LOGIN_ERRO_INTERNO) {
            $erro = "interno";
        }
        $this->redirecionar($this->comVoltar(self::ROTA_ENTRAR . "?erro=" . $erro, $voltar));
    }

    /**
     * POST: encerra a sessão e o "Manter conectado" deste navegador e limpa o cookie do carrinho; o carrinho fica na conta.
     */
    public function sair() {
        self::esquecerConectado();
        Sessao::encerrar();
        Cookie::remover(ControllerCarrinho::COOKIE_CARRINHO);
        $this->redirecionar(self::ROTA_INICIO);
    }

    /**
     * POST do formulário de cadastro (nome, email, senha, confirmacao e voltar): cria o cliente e envia o link de confirmação.
     * E-mail já cadastrado recebe a mesma resposta (o dono é avisado por e-mail), e ninguém sai logado, para a tela não
     * revelar quais e-mails existem; o cliente entra em seguida com a senha que acabou de criar.
     */
    public function cadastrar() {
        $voltar = $this->getVoltar();
        $nome = $this->getTexto("nome");
        $email = $this->getEmail("email");
        $senha = $this->getRequest()->getParametro("senha");
        $confirmacao = $this->getRequest()->getParametro("confirmacao");

        $validate = new Validate();
        $validate->required("nome", $nome)->max("nome", $nome, ControllerUsuario::TAMANHO_NOME);
        $validate->required("email", $email)->email("email", $email)->max("email", $email, ControllerUsuario::TAMANHO_EMAIL);
        $validate->required("senha", $senha)->password("senha", $senha);
        if (!is_string($senha) || $senha !== $confirmacao) {
            $validate->addError("confirmacao", "As senhas não conferem.");
        }
        if (!$validate->check()) {
            $campo = array_key_first($validate->getErrors());
            $this->redirecionar($this->comVoltar(self::ROTA_CADASTRO . "?erro=" . self::ERROS_CADASTRO[$campo], $voltar));
            return;
        }

        $tentativa = $this->registrarTentativa($email, ModelLogin::TIPO_CADASTRO);
        if ($tentativa === null) {
            $this->redirecionar($this->comVoltar(self::ROTA_CADASTRO . "?erro=interno", $voltar));
            return;
        }
        if ($this->isCadastroBloqueado($tentativa)) {
            $this->redirecionar($this->comVoltar(self::ROTA_CADASTRO . "?erro=bloqueado", $voltar));
            return;
        }

        // O hash é gerado mesmo se o e-mail já existir, para os dois casos levarem o mesmo tempo.
        $hash = Criptografia::gerarHash($senha);
        $persistencia = new PersistenciaUsuario();
        $existente = $persistencia->getByEmail($email);
        if ($existente === null && $persistencia->isErro()) {
            $this->redirecionar($this->comVoltar(self::ROTA_CADASTRO . "?erro=interno", $voltar));
            return;
        }

        $novo = null;
        if ($existente === null) {
            $usuario = new ModelUsuario();
            $usuario->setNome($nome);
            $usuario->setEmail($email);
            $usuario->setSenha($hash);
            $usuario->setTipo(ModelUsuario::TIPO_CLIENTE);
            if ($persistencia->insere($usuario) !== null) {
                $novo = $usuario;
            } else if ($persistencia->isDuplicidade()) {
                // Outra requisição cadastrou o mesmo e-mail agora: segue como e-mail existente.
                $existente = $persistencia->getByEmail($email);
            } else {
                $this->redirecionar($this->comVoltar(self::ROTA_CADASTRO . "?erro=interno", $voltar));
                return;
            }
        }

        $this->redirecionar($this->comVoltar(self::ROTA_ENTRAR . "?cadastro=1", $voltar));
        Ambiente::encerrarResposta();
        if ($novo !== null) {
            $this->enviarVerificacao($novo);
            return;
        }
        if ($existente !== null) {
            $this->avisarContaExistente($existente);
        }
    }

    /**
     * POST da tela aberta pelo link do e-mail (campo token): confirma o e-mail, sem exigir login, e apaga os links de
     * confirmação do usuário. O clique no botão evita que leitores de link do e-mail confirmem sozinhos.
     */
    public function verificar() {
        $tokenPublico = $this->getTexto("token");
        $persistenciaToken = new PersistenciaToken();
        $token = $persistenciaToken->getValido($tokenPublico, ModelToken::TIPO_VERIFICACAO);
        if ($token === null && $persistenciaToken->isErro()) {
            $this->redirecionar(self::ROTA_VERIFICAR . "?erro=interno");
            return;
        }
        if ($token === null) {
            $this->redirecionar(self::ROTA_VERIFICAR . "?erro=link");
            return;
        }

        $persistencia = new PersistenciaUsuario();
        if (!$persistencia->marcarVerificado($token->getIdUsuario())) {
            $this->redirecionar(self::ROTA_VERIFICAR . "?erro=interno");
            return;
        }
        $persistenciaToken->removerPorUsuarioTipo($token->getIdUsuario(), ModelToken::TIPO_VERIFICACAO);
        $this->redirecionar(self::ROTA_VERIFICAR . "?verificado=1");
    }

    /**
     * POST (cliente logado): novo link de confirmação; no máximo um a cada 5 minutos, e só com o e-mail ainda não confirmado.
     */
    public function reenviarVerificacao() {
        $usuario = self::getUsuarioLogado();
        if ($usuario->isVerificado()) {
            $this->responderErro("Seu e-mail já está confirmado.", HttpStatus::UNPROCESSABLE_ENTITY);
            return;
        }
        $persistenciaToken = new PersistenciaToken();
        if ($persistenciaToken->isCriadoRecentemente($usuario->getId(), ModelToken::TIPO_VERIFICACAO, ModelToken::MINUTOS_REENVIO_VERIFICACAO)) {
            $this->responderErro("Enviamos um link há pouco. Aguarde alguns minutos para pedir outro.", HttpStatus::TOO_MANY_REQUESTS);
            return;
        }
        if (!$this->enviarVerificacao($usuario)) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSemConteudo();
    }

    /**
     * Painel, GET: clientes (só tipo cliente, sem contas excluídas) paginados no servidor (pagina, por_pagina, busca por nome ou
     * e-mail, ordem e direcao: ver lerPagina) com o nº de pedidos, o total pago e o último pedido de cada um numa só consulta;
     * filtro opcional verificado=sim|nao (e-mail confirmado). Sem ordem pedida, por nome.
     */
    public function listarPainel() {
        $pagina = $this->lerPagina(PersistenciaUsuario::ORDENS_CLIENTES);
        if ($pagina === null) {
            return;
        }
        $validate = new Validate();
        $verificado = null;
        $filtro = $this->getQueryTexto("verificado");
        if ($filtro === "sim") {
            $verificado = true;
        } else if ($filtro === "nao") {
            $verificado = false;
        } else if ($filtro !== null) {
            $validate->addError("verificado", "Filtro de e-mail confirmado inválido.");
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaUsuario();
        $clientes = $persistencia->getPaginaClientes($verificado, $pagina);
        if ($clientes === null) {
            $this->responderErroInterno();
            return;
        }
        foreach ($clientes as $cliente) {
            $cliente->setPainel(true);
        }
        $this->responderPagina($clientes, $pagina);
    }

    /**
     * Painel, GET (id): a conta do cliente (nome, e-mail, telefone, confirmação, cadastro e nº de endereços) e os pedidos dele no
     * formato resumido. Excluído, administrador ou inexistente = 404. Consultar grava "cliente.ver" na auditoria (só o id do
     * cliente; nenhum dado pessoal); se a gravação falhar, responde 500.
     */
    public function detalharPainel() {
        $id = $this->getQueryInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_CLIENTE_NAO_ENCONTRADO);
            return;
        }
        $persistencia = new PersistenciaUsuario();
        $cliente = $persistencia->getClientePainel($id);
        if ($cliente === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($cliente === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_CLIENTE_NAO_ENCONTRADO);
            return;
        }

        $persistenciaPedido = new PersistenciaPedido();
        $pedidos = $persistenciaPedido->carregarDevolucoes($persistenciaPedido->carregarItens($persistenciaPedido->getByUsuario($id)));
        if ($pedidos === null) {
            $this->responderErroInterno();
            return;
        }
        foreach ($pedidos as $pedido) {
            $pedido->setResumido(true);
        }
        if (!$this->auditar(ModelAuditoria::CLIENTE_VER, ModelAuditoria::ENTIDADE_USUARIO, $id, null, null)) {
            $this->responderErroInterno();
            return;
        }
        $cliente->setPedidos($pedidos);
        $cliente->setPainel(true);
        $this->responderSucesso($cliente);
    }

    /**
     * Painel, POST (id): reenvia o link de confirmação do e-mail de um cliente ainda não confirmado (422 se já confirmado; um
     * link a cada 5 minutos, 429; inexistente ou excluído, 404). Grava "cliente.reenviar" na auditoria e envia o e-mail
     * depois da resposta.
     */
    public function reenviarPainel() {
        $id = $this->getInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_CLIENTE_NAO_ENCONTRADO);
            return;
        }
        $persistencia = new PersistenciaUsuario();
        $cliente = $persistencia->getClientePainel($id);
        if ($cliente === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($cliente === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_CLIENTE_NAO_ENCONTRADO);
            return;
        }
        if ($cliente->isVerificado()) {
            $this->responderErro("O e-mail deste cliente já está confirmado.", HttpStatus::UNPROCESSABLE_ENTITY);
            return;
        }
        $persistenciaToken = new PersistenciaToken();
        if ($persistenciaToken->isCriadoRecentemente($id, ModelToken::TIPO_VERIFICACAO, ModelToken::MINUTOS_REENVIO_VERIFICACAO)) {
            $this->responderErro("Já enviamos um link há pouco. Aguarde alguns minutos para pedir outro.", HttpStatus::TOO_MANY_REQUESTS);
            return;
        }
        $depois = ["confirmacao" => "reenviada"];
        if (!$this->auditar(ModelAuditoria::CLIENTE_REENVIAR, ModelAuditoria::ENTIDADE_USUARIO, $id, null, $depois)) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSemConteudo();
        Ambiente::encerrarResposta();
        $this->enviarVerificacao($cliente);
    }

    /**
     * POST (nome, telefone opcional): altera os dados do cliente logado. O telefone vai só com DDD e número (10 ou 11 dígitos).
     */
    public function alterarDados() {
        $nome = $this->getTexto("nome");
        $telefone = $this->normalizarTelefone($this->getTexto("telefone"));

        $validate = new Validate();
        $validate->required("nome", $nome)->max("nome", $nome, ControllerUsuario::TAMANHO_NOME);
        if ($telefone !== null && !ModelPedido::isTelefoneValido($telefone)) {
            $validate->addError("telefone", "Informe o telefone com DDD, com 10 ou 11 dígitos.");
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $usuario = self::getUsuarioLogado();
        $usuario->setNome($nome);
        $usuario->setTelefone($telefone);
        $persistencia = new PersistenciaUsuario();
        if (!$persistencia->definirDados($usuario->getId(), $nome, $telefone)) {
            $this->responderErro("Não foi possível salvar os dados. Tente novamente.", HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }
        $this->responderSucesso($usuario);
    }

    /**
     * POST (senha_atual, senha, confirmacao): troca a senha do cliente logado. A senha atual segue o limite de falhas do
     * login. Desconecta os outros navegadores (apaga os tokens e troca a assinatura) e mantém este logado.
     */
    public function alterarSenha() {
        $senhaAtual = $this->getRequest()->getParametro("senha_atual");
        $senha = $this->getRequest()->getParametro("senha");
        $confirmacao = $this->getRequest()->getParametro("confirmacao");
        $usuario = self::getUsuarioLogado();

        $validate = new Validate();
        if (!$this->conferirSenhaAtual($usuario, $senhaAtual, $validate)) {
            return;
        }
        $validate->required("senha", $senha)->password("senha", $senha);
        if (!is_string($senha) || $senha !== $confirmacao) {
            $validate->addError("confirmacao", "As senhas não conferem.");
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $usuario->setSenha(Criptografia::gerarHash($senha));
        $persistencia = new PersistenciaUsuario();
        if (!$persistencia->definirSenha($usuario->getId(), $usuario->getSenha())) {
            $this->responderErro("Não foi possível alterar a senha. Tente novamente.", HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }

        $persistenciaToken = new PersistenciaToken();
        $persistenciaToken->removerPorUsuario($usuario->getId());
        Sessao::atualizarAssinatura($usuario->getAssinaturaSessao());
        if (Cookie::get(self::COOKIE_CONECTADO) !== null) {
            self::manterConectado($usuario);
        }
        $this->responderSemConteudo();
    }

    /**
     * GET: baixa os dados do cliente logado (conta, endereços, pedidos com itens e as versões dos termos e da privacidade
     * aceitas) num arquivo JSON "meus-dados-AAAAMMDD.json". Nunca leva senha, hash, tokens, segredo das duas etapas nem a chave
     * interna do pedido; o CPF sai mascarado. Somente leitura: não grava nada.
     */
    public function exportar() {
        $usuario = self::getUsuarioLogado();
        $persistenciaEndereco = new PersistenciaEndereco();
        $enderecos = $persistenciaEndereco->getByUsuario($usuario->getId());
        $persistenciaPedido = new PersistenciaPedido();
        $pedidos = $persistenciaPedido->carregarDevolucoes($persistenciaPedido->carregarItens($persistenciaPedido->getByUsuario($usuario->getId())));
        // E54: as avaliações do titular (nota, comentário, situação, data e produto).
        $persistenciaAvaliacao = new PersistenciaAvaliacao();
        $avaliacoes = $persistenciaAvaliacao->getByUsuario($usuario->getId());
        // E55: as inscrições na newsletter do titular (e-mail atual e antigos).
        $persistenciaInscricao = new PersistenciaInscricao();
        $inscricoes = $persistenciaInscricao->getDoTitular($usuario->getId(), $usuario->getEmail());
        // Favoritos, avisos de reposição e carrinho da conta, lidos por id_usuario mesmo com as funcionalidades desligadas.
        $persistenciaFavorito = new PersistenciaFavorito();
        $favoritos = $persistenciaFavorito->getExportacao($usuario->getId());
        $persistenciaAviso = new PersistenciaAviso();
        $avisos = $persistenciaAviso->getTodosDoUsuario($usuario->getId());
        $persistenciaCarrinho = new PersistenciaCarrinho();
        $carrinho = $persistenciaCarrinho->carregarRelacionamentos($persistenciaCarrinho->getByDono((int) $usuario->getId()));
        // E58: os chamados de atendimento do titular, com as mensagens.
        $persistenciaChamado = new PersistenciaChamado();
        $persistenciaMensagem = new PersistenciaMensagem();
        $chamados = $persistenciaChamado->getByUsuario($usuario->getId());
        if ($chamados !== null) {
            foreach ($chamados as $chamado) {
                $mensagens = $persistenciaMensagem->getByChamado($chamado->getId());
                if ($mensagens === null) {
                    $chamados = null;
                    break;
                }
                $chamado->setMensagens($mensagens);
            }
        }
        // E58: as dúvidas do titular sobre produtos.
        $persistenciaDuvida = new PersistenciaDuvida();
        $duvidas = $persistenciaDuvida->getByUsuario($usuario->getId());
        if ($enderecos === null || $pedidos === null || $avaliacoes === null || $chamados === null || $duvidas === null || $inscricoes === null || $favoritos === null || $avisos === null || $carrinho === null) {
            $this->responderErroInterno();
            return;
        }

        $exportacao = new ModelExportacao();
        $exportacao->setChamados($chamados);
        $exportacao->setDuvidas($duvidas);
        $exportacao->setAvaliacoes($avaliacoes);
        $exportacao->setInscricoes($inscricoes);
        $exportacao->setFavoritos($favoritos);
        $exportacao->setAvisos($avisos);
        $exportacao->setCarrinho($carrinho);
        $exportacao->setGeradoEm(DateUtils::currentDateTime());
        $exportacao->setUsuario($usuario);
        $exportacao->setEnderecos($enderecos);
        $exportacao->setPedidos($pedidos);
        Json::enviar($exportacao, "meus-dados-" . date("Ymd") . ".json");
    }

    /**
     * POST (senha_atual, confirmacao = "EXCLUIR"): exclui a conta do cliente logado por anonimização. A senha atual segue o limite
     * de falhas do login. Com pedido em andamento (aguardando no prazo, pago e não concluído, em revisão, estorno pendente ou
     * devolução aberta) responde 422 e nada muda. Numa transação, com a linha do usuário travada: troca nome, e-mail e senha,
     * zera telefone e duas etapas, apaga endereços, carrinho, favoritos, avisos de reposição, a inscrição na newsletter e tokens e audita. Os pedidos ficam como estão (obrigação fiscal).
     * Depois encerra a sessão, remove o "Manter conectado" e o cookie do carrinho e responde 204.
     */
    public function excluir() {
        $senhaAtual = $this->getRequest()->getParametro("senha_atual");
        $confirmacao = $this->getRequest()->getParametro("confirmacao");
        $usuario = self::getUsuarioLogado();

        $validate = new Validate();
        if ($confirmacao !== ModelUsuario::CONFIRMACAO_EXCLUSAO) {
            $validate->addError("confirmacao", "Digite " . ModelUsuario::CONFIRMACAO_EXCLUSAO . " para confirmar a exclusão.");
        }
        if (!$this->conferirSenhaAtual($usuario, $senhaAtual, $validate)) {
            return;
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $id = (int) $usuario->getId();
        $emAberto = false;
        $excluiu = $this->emTransacao(function () use ($id, &$emAberto) {
            $persistenciaUsuario = new PersistenciaUsuario();
            $travado = $persistenciaUsuario->bloquearPorId($id);
            if ($travado === null || $travado->isExcluido()) {
                return false;
            }
            $persistenciaPedido = new PersistenciaPedido();
            $abertos = $persistenciaPedido->contarEmAberto($id);
            if ($abertos === null) {
                return false;
            }
            if ($abertos > 0) {
                $emAberto = true;
                return false;
            }
            // A senha vira o hash de um token que ninguém conhece: a conta anonimizada nunca mais entra.
            $senhaHash = Criptografia::gerarHash(Criptografia::gerarToken());
            $persistenciaEndereco = new PersistenciaEndereco();
            $persistenciaCarrinho = new PersistenciaCarrinho();
            $persistenciaToken = new PersistenciaToken();
            $persistenciaFavorito = new PersistenciaFavorito();
            $persistenciaAviso = new PersistenciaAviso();
            // E55: o e-mail antigo não pode ficar guardado na newsletter depois da exclusão.
            $persistenciaInscricao = new PersistenciaInscricao();
            if (!$persistenciaInscricao->removerPorUsuario($id, $travado->getEmail())) {
                return false;
            }
            // E-mails de reposição, carrinho, campanha e atendimento: os não enviados somem, os enviados ficam sem o e-mail antigo.
            $persistenciaNotificacao = new PersistenciaNotificacao();
            $emailAnonimo = ModelUsuario::getEmailExcluido($id);
            if (!$persistenciaNotificacao->removerNaoEnviadasDoEmail($travado->getEmail())
                || !$persistenciaNotificacao->anonimizarEnviadasDoEmail($travado->getEmail(), $emailAnonimo)) {
                return false;
            }
            return $persistenciaUsuario->anonimizar($id, $senhaHash)
                && $persistenciaEndereco->removerPorUsuario($id)
                && $persistenciaCarrinho->removerPorDono($id)
                && $persistenciaFavorito->removerPorUsuario($id)
                && $persistenciaAviso->removerPorUsuario($id)
                && $persistenciaToken->removerPorUsuario($id)
                && $this->auditar(ModelAuditoria::USUARIO_EXCLUIR, ModelAuditoria::ENTIDADE_USUARIO, $id, null, ModelUsuario::getRecorteExclusaoAuditoria());
        });
        if ($emAberto) {
            $this->responderErro(self::MENSAGEM_EXCLUSAO_EM_ABERTO, HttpStatus::UNPROCESSABLE_ENTITY);
            return;
        }
        if (!$excluiu) {
            $this->responderErroInterno();
            return;
        }

        self::esquecerConectado();
        Sessao::encerrar();
        Cookie::remover(ControllerCarrinho::COOKIE_CARRINHO);
        $this->responderSemConteudo();
    }

    /**
     * POST (email, senha_atual): pede a troca do e-mail. O link de confirmação vai para o NOVO endereço e o e-mail da conta
     * só muda depois do clique (confirmarEmail); o antigo recebe um aviso. Um link válido por vez, um pedido a cada 5 minutos.
     * Novo e-mail já cadastrado recebe a mesma resposta (sem link; o dono é avisado), para a tela não revelar quem tem conta.
     */
    public function alterarEmail() {
        $email = $this->getEmail("email");
        $senhaAtual = $this->getRequest()->getParametro("senha_atual");
        $usuario = self::getUsuarioLogado();

        $validate = new Validate();
        $validate->required("email", $email)->email("email", $email)->max("email", $email, ControllerUsuario::TAMANHO_EMAIL);
        if ($email !== null && strcasecmp($email, $usuario->getEmail()) === 0) {
            $validate->addError("email", "Este já é o e-mail da sua conta.");
        }
        if (!$this->conferirSenhaAtual($usuario, $senhaAtual, $validate)) {
            return;
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistenciaToken = new PersistenciaToken();
        if ($persistenciaToken->isCriadoRecentemente($usuario->getId(), ModelToken::TIPO_EMAIL, ModelToken::MINUTOS_REENVIO_EMAIL)) {
            $this->responderErro("Enviamos um link há pouco. Aguarde alguns minutos para pedir outro.", HttpStatus::TOO_MANY_REQUESTS);
            return;
        }
        $persistencia = new PersistenciaUsuario();
        $existente = $persistencia->getByEmail($email);
        if ($existente === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }

        $persistenciaToken->removerExpirados();
        $persistenciaToken->removerPorUsuarioTipo($usuario->getId(), ModelToken::TIPO_EMAIL);
        $token = $persistenciaToken->criar($usuario->getId(), ModelToken::TIPO_EMAIL, ModelToken::MINUTOS_EMAIL);
        if ($token === null || !$persistencia->marcarEmailNovo($usuario->getId(), $email)) {
            $this->responderErroInterno();
            return;
        }

        $this->responderSemConteudo();
        Ambiente::encerrarResposta();
        if ($existente !== null) {
            $this->avisarContaExistente($existente);
            return;
        }
        $this->enviarTrocaEmail($usuario, $email, $token);
    }

    /**
     * POST da tela aberta pelo link enviado ao novo e-mail (campo token), sem exigir login: troca o e-mail da conta, que já
     * nasce confirmado, e apaga todos os tokens do usuário (os outros navegadores perdem o "Manter conectado").
     */
    public function confirmarEmail() {
        $tokenPublico = $this->getTexto("token");
        $persistenciaToken = new PersistenciaToken();
        $token = $persistenciaToken->getValido($tokenPublico, ModelToken::TIPO_EMAIL);
        if ($token === null && $persistenciaToken->isErro()) {
            $this->redirecionar(self::ROTA_CONFIRMAR_EMAIL . "?erro=interno");
            return;
        }
        if ($token === null) {
            $this->redirecionar(self::ROTA_CONFIRMAR_EMAIL . "?erro=link");
            return;
        }

        $persistencia = new PersistenciaUsuario();
        $usuario = $persistencia->getById($token->getIdUsuario());
        if ($usuario === null && $persistencia->isErro()) {
            $this->redirecionar(self::ROTA_CONFIRMAR_EMAIL . "?erro=interno");
            return;
        }
        $emailNovo = null;
        if ($usuario !== null) {
            $emailNovo = $usuario->getEmailNovo();
        }
        if ($emailNovo === null || $emailNovo === "") {
            $this->redirecionar(self::ROTA_CONFIRMAR_EMAIL . "?erro=link");
            return;
        }

        $emailAntigo = $usuario->getEmail();
        $resultado = $persistencia->trocarEmail($usuario->getId(), $emailNovo);
        if ($resultado === null) {
            $this->redirecionar(self::ROTA_CONFIRMAR_EMAIL . "?erro=interno");
            return;
        }
        if ($resultado !== PersistenciaUsuario::TROCA_OK) {
            // Outro usuário ficou com o e-mail (ou o pedido mudou): o link não vale mais e a resposta não diz o motivo.
            $persistenciaToken->removerPorUsuarioTipo($usuario->getId(), ModelToken::TIPO_EMAIL);
            $this->redirecionar(self::ROTA_CONFIRMAR_EMAIL . "?erro=link");
            return;
        }
        $persistenciaToken->removerPorUsuario($usuario->getId());
        // E55: o consentimento da newsletter era do e-mail antigo e não migra: a inscrição dele é descadastrada (falha só vai para o Log).
        $persistenciaInscricao = new PersistenciaInscricao();
        if ($persistenciaInscricao->descadastrarPorEmail($emailAntigo) === null) {
            Log::erro("Falha ao descadastrar a newsletter na troca de e-mail");
        }
        // Os avisos de reposição pendentes passam a ir para o e-mail novo (falha só vai para o Log).
        $persistenciaAviso = new PersistenciaAviso();
        if ($persistenciaAviso->trocarEmailPendentes($usuario->getId(), $emailNovo) === null) {
            Log::erro("Falha ao atualizar o e-mail dos avisos de reposição na troca de e-mail");
        }
        // O e-mail entra na assinatura: as outras sessões caem; esta, se for do mesmo usuário, continua.
        if ((int) Sessao::getIdUsuario() === (int) $usuario->getId()) {
            $usuario->setEmail($emailNovo);
            Sessao::atualizarAssinatura($usuario->getAssinaturaSessao());
        }
        $this->redirecionar(self::ROTA_CONFIRMAR_EMAIL . "?confirmado=1");
    }

    /**
     * Confere a senha atual com o mesmo limite de falhas do login (a tentativa fica na tabela login). Em bloqueio, erro no
     * banco ou senha errada já responde (com os erros acumulados em $validate) e devolve false.
     */
    private function conferirSenhaAtual($usuario, $senhaAtual, $validate) {
        $tentativa = $this->registrarTentativa($usuario->getEmail());
        if ($tentativa === null) {
            $this->responderErroInterno();
            return false;
        }
        if ($this->isTentativaBloqueada($tentativa)) {
            $validate->addError("senha_atual", ControllerUsuario::MENSAGEM_BLOQUEIO);
            $this->responderErroValidacao($validate);
            return false;
        }
        if (!is_string($senhaAtual) || !Criptografia::verificarSenha($senhaAtual, $usuario->getSenha())) {
            $validate->addError("senha_atual", "A senha atual não confere.");
            $this->responderErroValidacao($validate);
            return false;
        }
        $this->confirmarTentativa($tentativa);
        return true;
    }

    /**
     * Telefone só com dígitos: sem o DDI 55 quando vier com ele (12 ou 13 dígitos); vazio vira null.
     */
    private function normalizarTelefone($telefone) {
        if ($telefone === null) {
            return null;
        }
        $digitos = preg_replace("/\D/", "", $telefone);
        if ($digitos === "") {
            return null;
        }
        if (strlen($digitos) >= 12 && str_starts_with($digitos, "55")) {
            $digitos = substr($digitos, 2);
        }
        return $digitos;
    }

    /**
     * Manda o link ao novo e-mail e o aviso ao e-mail antigo (sem o endereço novo inteiro); falha só vai para o Log.
     */
    private function enviarTrocaEmail($usuario, $emailNovo, $token) {
        $link = URL_SITE . self::ROTA_CONFIRMAR_EMAIL . "?token=" . $token;
        $loja = $this->getNomeLoja();
        $mail = new Mail();
        $mail->setPara($emailNovo);
        $mail->setAssunto(self::ASSUNTO_TROCA_EMAIL);
        $mail->setMensagem("Olá, " . $usuario->getNome() . ".\n\n"
            . "Para trocar o e-mail da sua conta na " . $loja . " por este endereço, acesse o link abaixo em até 24 horas:\n\n"
            . "$link\n\n"
            . "Até o clique, você continua entrando com o e-mail anterior.\n"
            . "Se não foi você, ignore este e-mail: nada será alterado.\n");
        $mail->enviar();

        $aviso = new Mail();
        $aviso->setPara($usuario->getEmail());
        $aviso->setAssunto(self::ASSUNTO_AVISO_TROCA_EMAIL);
        $aviso->setMensagem("Olá, " . $usuario->getNome() . ".\n\n"
            . "Foi pedida a troca do e-mail da sua conta na " . $loja . " para " . $this->mascararEmail($emailNovo) . ". "
            . "A troca só vale depois que o link enviado a esse endereço for aberto.\n\n"
            . "Se não foi você, troque a sua senha: " . URL_SITE . self::ROTA_RECUPERAR . "\n");
        $aviso->enviar();
    }

    /**
     * a***@dominio.com: só a primeira letra e o domínio.
     */
    private function mascararEmail($email) {
        $partes = explode("@", $email, 2);
        if (count($partes) !== 2) {
            return "***";
        }
        return mb_substr($partes[0], 0, 1) . "***@" . $partes[1];
    }

    /**
     * Gera o link de confirmação (um válido por vez, por 24 horas) e manda o e-mail; falha no envio só vai para o Log.
     * Retorna false se não conseguiu gravar o token.
     */
    private function enviarVerificacao($usuario) {
        $persistenciaToken = new PersistenciaToken();
        $persistenciaToken->removerExpirados();
        $persistenciaToken->removerPorUsuarioTipo($usuario->getId(), ModelToken::TIPO_VERIFICACAO);
        $token = $persistenciaToken->criar($usuario->getId(), ModelToken::TIPO_VERIFICACAO, ModelToken::MINUTOS_VERIFICACAO);
        if ($token === null) {
            return false;
        }

        $link = URL_SITE . self::ROTA_VERIFICAR . "?token=" . $token;
        $mail = new Mail();
        $mail->setPara($usuario->getEmail());
        $mail->setAssunto(self::ASSUNTO_VERIFICACAO);
        $mail->setMensagem("Olá, " . $usuario->getNome() . ".\n\n"
            . "Para confirmar o seu e-mail na " . $this->getNomeLoja() . ", acesse o link abaixo em até 24 horas:\n\n"
            . "$link\n\n"
            . "Com o e-mail confirmado, você pode finalizar as suas compras.\n"
            . "Se você não criou esta conta, ignore este e-mail.\n");
        $mail->enviar();
        return true;
    }

    /**
     * Cadastro com um e-mail que já tem conta: avisa o dono, com os links de entrar e de recuperar a senha da área dele.
     */
    private function avisarContaExistente($usuario) {
        $entrar = URL_SITE . self::ROTA_ENTRAR;
        $recuperar = URL_SITE . self::ROTA_RECUPERAR;
        if ($usuario->isAdmin()) {
            $entrar = URL_SITE . self::ROTA_LOGIN;
            $recuperar = URL_SITE . "/admin/recuperar-senha";
        }
        $mail = new Mail();
        $mail->setPara($usuario->getEmail());
        $mail->setAssunto(self::ASSUNTO_CONTA_EXISTENTE);
        $mail->setMensagem("Olá, " . $usuario->getNome() . ".\n\n"
            . "Alguém tentou criar uma conta na " . $this->getNomeLoja() . " com este e-mail, que já está cadastrado.\n\n"
            . "Se foi você, entre com a sua senha:\n$entrar\n\n"
            . "Se esqueceu a senha, peça um link para criar uma nova:\n$recuperar\n\n"
            . "Se não foi você, ignore este e-mail: nada foi alterado na sua conta.\n");
        $mail->enviar();
    }

    /** Nome atual da loja, usado nos e-mails. */
    /** Nome atual da loja, usado nos e-mails. */
    private function getNomeLoja() {
        $persistenciaLoja = new PersistenciaLoja();
        $loja = $persistenciaLoja->getAtualOuPadrao();
        return $loja->getNome();
    }

    /**
     * Campo voltar do formulário: só caminho interno da loja ("/carrinho"); externo, painel, API ou tela de acesso vira null.
     */
    private function getVoltar() {
        $voltar = $this->getTexto("voltar");
        if ($voltar === null || mb_strlen($voltar) > self::TAMANHO_VOLTAR) {
            return null;
        }
        if (!str_starts_with($voltar, "/") || str_starts_with($voltar, "//") || str_contains($voltar, "\\")
            || preg_match("/[\\x00-\\x20\\x7F]/", $voltar) === 1) {
            return null;
        }
        $caminho = parse_url($voltar, PHP_URL_PATH);
        if (!is_string($caminho)) {
            return null;
        }
        // "/./admin" e "/x/../admin" viram "/admin" no navegador: caminho com segmento começando em ponto é recusado.
        $caminho = "/" . trim(strtolower(rawurldecode($caminho)), "/");
        if (str_contains($caminho, "/.")) {
            return null;
        }
        foreach (self::VOLTAR_PROIBIDOS as $proibido) {
            if ($caminho === $proibido || str_starts_with($caminho, $proibido . "/")) {
                return null;
            }
        }
        return $voltar;
    }

    /**
     * Acrescenta o ?voltar= (já conferido) à rota de retorno, para o próximo envio do formulário ainda voltar à página certa.
     */
    private function comVoltar($rota, $voltar) {
        if ($voltar === null) {
            return $rota;
        }
        return $rota . "&voltar=" . rawurlencode($voltar);
    }

}
