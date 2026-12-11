<?php

namespace Controller;

use Model\ModelAuditoria;
use Model\ModelLogin;
use Model\ModelRecuperacao;
use Model\ModelCarrinho;
use Model\ModelToken;
use Persistencia\PersistenciaAuditoria;
use Persistencia\PersistenciaLogin;
use Persistencia\PersistenciaRecuperacao;
use Persistencia\PersistenciaToken;
use Persistencia\PersistenciaUsuario;
use Throwable;
use Utils\Conexao;
use Utils\Cookie;
use Utils\Criptografia;
use Utils\HttpRequest;
use Utils\HttpResponse;
use Utils\HttpStatus;
use Utils\Log;
use Utils\Pagina;
use Utils\Sanitizacao;
use Utils\Sessao;
use Utils\Totp;

/**
 * Base dos controllers da API: leitura sanitizada dos parâmetros e respostas JSON padrão.
 * Login e CSRF já são conferidos pelo ControllerRoute antes de chegar aqui.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
abstract class ControllerPadrao {

    const MENSAGEM_ERRO_VALIDACAO = "Verifique os dados informados.";
    const MENSAGEM_NAO_ENCONTRADO = "Registro não encontrado.";
    const COOKIE_CONECTADO = "LUCICONECTADO";

    private static $usuarioLogado = null;
    private static $usuarioCarregado = false;
    private static $erroUsuarioLogado = false;

    private $request;
    private $response;

    /**
     * Cria a requisição e a resposta da chamada atual.
     */
    public function __construct() {
        $this->request = new HttpRequest();
        $this->response = new HttpResponse();
    }

    /**
     * Requisição HTTP atual.
     */
    protected function getRequest() {
        return $this->request;
    }

    /**
     * Resposta HTTP atual.
     */
    protected function getResponse() {
        return $this->response;
    }

    /**
     * Executa a operação (função sem parâmetro que devolve true se deu certo) numa transação: confirma se devolveu true e o
     * commit passou; senão desfaz. Exceção vai para o Log. Devolve true só se confirmou.
     */
    protected function emTransacao($operacao) {
        if (!Conexao::iniciarTransacao()) {
            return false;
        }
        try {
            if ($operacao() === true && Conexao::confirmarTransacao()) {
                return true;
            }
        } catch (Throwable $ex) {
            Log::erro("Erro na transação", $ex);
        }
        Conexao::desfazerTransacao();
        return false;
    }

    /**
     * Grava o registro de auditoria (só insere) com o administrador logado e o IP; dentro da transação da mudança (false = desfazer).
     * antes e depois são os recortes dos models (campo => valor, sem segredos); null ou vazio grava NULL.
     */
    protected function auditar($acao, $entidade, $idEntidade, $antes, $depois) {
        try {
            $ip = $this->request->getIp();
            if ($ip === "") {
                $ip = null;
            }
            $auditoria = new ModelAuditoria();
            $auditoria->setIdUsuario($this->getIdUsuarioLogado());
            $auditoria->setAcao($acao);
            $auditoria->setEntidade($entidade);
            $auditoria->setIdEntidade($idEntidade);
            $auditoria->setRecorteAntes($antes);
            $auditoria->setRecorteDepois($depois);
            $auditoria->setIp($ip);
            $persistencia = new PersistenciaAuditoria();
            return $persistencia->insere($auditoria) !== null;
        } catch (Throwable $ex) {
            Log::erro("Erro ao gravar a auditoria", $ex);
            return false;
        }
    }

    /**
     * Como auditar, para uma edição: registra só os campos que mudaram entre os recortes; se nada mudou, não grava e devolve true.
     */
    protected function auditarAlteracao($acao, $entidade, $idEntidade, $antes, $depois) {
        $alteradosAntes = ModelAuditoria::getAlterados($antes, $depois);
        $alteradosDepois = ModelAuditoria::getAlterados($depois, $antes);
        if (empty($alteradosAntes) && empty($alteradosDepois)) {
            return true;
        }
        return $this->auditar($acao, $entidade, $idEntidade, $alteradosAntes, $alteradosDepois);
    }

    /**
     * Parâmetro do corpo (JSON ou formulário) como texto limpo, ou null.
     */
    protected function getTexto($nome) {
        return Sanitizacao::texto($this->request->getParametro($nome));
    }

    /**
     * Parâmetro do corpo como inteiro, ou null se inválido.
     */
    protected function getInteiro($nome) {
        return Sanitizacao::inteiro($this->request->getParametro($nome));
    }

    /**
     * Parâmetro do corpo como decimal (aceita 10,5 e 1.234,56), ou null.
     */
    protected function getDecimal($nome) {
        return Sanitizacao::decimal($this->request->getParametro($nome));
    }

    /**
     * Parâmetro do corpo como e-mail normalizado, ou null se inválido.
     */
    protected function getEmail($nome) {
        return Sanitizacao::email($this->request->getParametro($nome));
    }

    /**
     * Parâmetro do corpo como sim/não (booleano), ou null.
     */
    protected function getBooleano($nome) {
        return Sanitizacao::booleano($this->request->getParametro($nome));
    }

    /**
     * Parâmetro do corpo com vários valores (campo[] do formulário) como lista de textos limpos.
     */
    protected function getListaTexto($nome) {
        return Sanitizacao::listaTexto($this->request->getParametro($nome));
    }

    /**
     * Parâmetro da query string (?nome=valor) como texto limpo, ou null.
     */
    protected function getQueryTexto($nome) {
        return Sanitizacao::texto($this->request->getQuery($nome));
    }

    /**
     * Parâmetro da query string como inteiro, ou null.
     */
    protected function getQueryInteiro($nome) {
        return Sanitizacao::inteiro($this->request->getQuery($nome));
    }

    /**
     * Responde 200 (ou o status dado) com os dados e o meta opcional.
     */
    protected function responderSucesso($dados, $status = HttpStatus::OK, $meta = null) {
        $this->response->sucesso($dados, $status, $meta);
    }

    /**
     * Responde a lista da página com o meta {pagina, porPagina, total} (a Pagina já com o total preenchido).
     */
    protected function responderPagina($itens, $pagina) {
        $this->response->sucesso($itens, HttpStatus::OK, $pagina);
    }

    /**
     * Lê da query string pagina, por_pagina (no máximo Pagina::POR_PAGINA_MAXIMO), busca, ordem e direcao ("asc" ou "desc").
     * ordens é o mapa fixo da tela (nome público => coluna): ordem ou direção fora dele responde 422 e retorna null.
     */
    protected function lerPagina($ordens) {
        $pagina = new Pagina();
        $pagina->setPagina($this->getQueryInteiro("pagina"));
        $pagina->setPorPagina($this->getQueryInteiro("por_pagina"));
        $pagina->setBusca($this->getQueryTexto("busca"));

        $ordem = $this->getQueryTexto("ordem");
        if ($ordem !== null) {
            if (!isset($ordens[$ordem])) {
                $this->responderErro("Ordenação inválida.", HttpStatus::UNPROCESSABLE_ENTITY);
                return null;
            }
            $pagina->setOrdem($ordem);
        }
        $direcao = $this->getQueryTexto("direcao");
        if ($direcao !== null) {
            if ($direcao !== "asc" && $direcao !== "desc") {
                $this->responderErro("Direção da ordenação inválida.", HttpStatus::UNPROCESSABLE_ENTITY);
                return null;
            }
            $pagina->setCrescente($direcao === "asc");
        }
        return $pagina;
    }

    /**
     * Responde 201 com o registro criado.
     */
    protected function responderCriado($dados) {
        $this->response->sucesso($dados, HttpStatus::CREATED);
    }

    /**
     * Responde 204, sem corpo.
     */
    protected function responderSemConteudo() {
        $this->response->semConteudo();
    }

    /**
     * Responde erro com a mensagem, o status e os detalhes opcionais.
     */
    protected function responderErro($mensagem, $status = HttpStatus::BAD_REQUEST, $detalhes = null) {
        $this->response->erro($mensagem, $status, $detalhes);
    }

    /**
     * Responde 500 com a mensagem genérica; o detalhe técnico já foi para o Log.
     */
    protected function responderErroInterno() {
        $this->response->erro(HttpResponse::MENSAGEM_ERRO_INTERNO, HttpStatus::INTERNAL_SERVER_ERROR);
    }

    /**
     * Responde 422 com o mapa campo => mensagem do Validate.
     */
    protected function responderErroValidacao($validate) {
        $this->response->erro(self::MENSAGEM_ERRO_VALIDACAO, HttpStatus::UNPROCESSABLE_ENTITY, $validate->getErrors());
    }

    /**
     * Responde 404 com a mensagem informada.
     */
    protected function responderNaoEncontrado($mensagem = self::MENSAGEM_NAO_ENCONTRADO) {
        $this->response->erro($mensagem, HttpStatus::NOT_FOUND);
    }

    /**
     * Redireciona (302) para um caminho interno da aplicação; endereços externos são recusados.
     */
    protected function redirecionar($caminho) {
        if (!str_starts_with($caminho, "/") || str_starts_with($caminho, "//")) {
            $caminho = "/";
        }
        header("Location: " . $caminho, true, 302);
    }

    /**
     * Id do usuário logado, já conferido pelo ControllerRoute nas rotas ->admin().
     */
    protected function getIdUsuarioLogado() {
        return Sessao::getIdUsuario();
    }

    /**
     * Usuário logado carregado do banco (uma vez por requisição), ou null; sem sessão, tenta o "Manter conectado". Desativado conta como sem login.
     * O tipo vem sempre do banco, nunca só da sessão; usado também pelo ControllerRoute.
     */
    public static function getUsuarioLogado() {
        if (!self::$usuarioCarregado) {
            self::$usuarioCarregado = true;
            self::$usuarioLogado = self::carregarUsuarioDaSessao();
            if (self::$usuarioLogado === null && !self::$erroUsuarioLogado) {
                self::$usuarioLogado = self::restaurarUsuarioConectado();
            }
        }
        return self::$usuarioLogado;
    }

    /**
     * Dono do carrinho desta requisição: o id (inteiro) do cliente logado, em qualquer aparelho, ou a chave (hash do token do
     * cookie LUCICARRINHO) do visitante e do administrador; null sem cookie válido (carrinho vazio).
     */
    protected function getDonoCarrinho() {
        $usuario = self::getUsuarioLogado();
        if ($usuario !== null && $usuario->isCliente()) {
            return (int) $usuario->getId();
        }
        $token = Cookie::get(ControllerCarrinho::COOKIE_CARRINHO);
        if (!ModelCarrinho::isTokenValido($token)) {
            return null;
        }
        return ModelCarrinho::getChavePorToken($token);
    }

    /**
     * Indica se getUsuarioLogado devolveu null por erro no banco (e não por falta de login): a sessão e o cookie são mantidos.
     */
    public static function isErroUsuarioLogado() {
        return self::$erroUsuarioLogado;
    }

    /**
     * Grava a tentativa (senha por padrão, ou cadastro/recuperação) como falha antes de conferir, para requisições em
     * paralelo não passarem do limite. Retorna o ModelLogin gravado, ou null se deu erro no banco.
     */
    protected function registrarTentativa($email, $tipo = ModelLogin::TIPO_LOGIN) {
        $login = new ModelLogin();
        $login->setEmail(mb_substr((string) $email, 0, ModelLogin::TAMANHO_EMAIL));
        $login->setIp($this->request->getIp());
        $login->setTipo($tipo);
        $login->setSucesso(false);
        $persistencia = new PersistenciaLogin();
        $tentativa = $persistencia->insere($login);
        // Retenção sem tarefa agendada: 1 em 100 tentativas apaga o que passou de 180 dias; falha só vai para o Log.
        if ($tentativa !== null && !Conexao::isTransacaoAtiva() && ModelLogin::isHoraDeLimpar()) {
            $persistencia->removerAntigos();
        }
        return $tentativa;
    }

    /**
     * Indica se a tentativa de senha passou do limite de falhas recentes (contando ela mesma); erro no banco bloqueia.
     */
    protected function isTentativaBloqueada($tentativa) {
        $persistencia = new PersistenciaLogin();
        $falhasEmailIp = $persistencia->contarFalhasRecentesPorEmailIp($tentativa->getEmail(), $tentativa->getIp());
        $falhasIp = $persistencia->contarFalhasRecentesPorIp($tentativa->getIp());
        return ModelLogin::isBloqueado($falhasEmailIp, $falhasIp);
    }

    /**
     * Indica se o IP da tentativa de cadastro (registrada com TIPO_CADASTRO) passou do limite da última hora.
     */
    protected function isCadastroBloqueado($tentativa) {
        $persistencia = new PersistenciaLogin();
        return ModelLogin::isCadastroBloqueado($persistencia->contarRecentesPorIpTipo($tentativa->getIp(), ModelLogin::TIPO_CADASTRO));
    }

    /**
     * Indica se o IP do pedido de recuperação (registrado com TIPO_RECUPERACAO) passou do limite da última hora.
     */
    protected function isRecuperacaoBloqueada($tentativa) {
        $persistencia = new PersistenciaLogin();
        return ModelLogin::isRecuperacaoBloqueada($persistencia->contarRecentesPorIpTipo($tentativa->getIp(), ModelLogin::TIPO_RECUPERACAO));
    }

    /**
     * Senha conferida: marca a tentativa como sucesso, o que zera só a contagem do e-mail naquele IP (a do IP continua).
     */
    protected function confirmarTentativa($tentativa) {
        $tentativa->setSucesso(true);
        $persistencia = new PersistenciaLogin();
        return $persistencia->altera($tentativa);
    }

    /**
     * Confere o segundo fator do usuário: código de 6 dígitos do aplicativo (gasta o passo: o mesmo código não vale de novo)
     * ou, se $aceitaRecuperacao, um código de recuperação (apagado numa transação). true confere, false não, null erro (no Log).
     */
    protected function conferirSegundoFator($usuario, $codigo, $aceitaRecuperacao) {
        $codigo = preg_replace("/\\s+/", "", (string) $codigo);
        if (Totp::isFormatoCodigo($codigo)) {
            $segredo = Totp::decifrar($usuario->getTotpSegredo());
            if ($segredo === null) {
                Log::erro("Duas etapas: segredo do usuário " . (int) $usuario->getId() . " não pôde ser decifrado (CHAVE_TOTP ausente ou diferente).");
                return null;
            }
            $passo = Totp::conferirCodigo($segredo, $codigo, $usuario->getTotpPasso());
            if ($passo === null) {
                return false;
            }
            $persistencia = new PersistenciaUsuario();
            $gravados = $persistencia->registrarPassoTotp($usuario->getId(), $passo);
            if ($gravados === null) {
                return null;
            }
            $usuario->setTotpPasso($passo);
            return $gravados === 1;
        }
        if (!$aceitaRecuperacao || ModelRecuperacao::normalizar($codigo) === null) {
            return false;
        }

        $persistenciaRecuperacao = new PersistenciaRecuperacao();
        $apagados = null;
        $gastou = $this->emTransacao(function () use ($persistenciaRecuperacao, $usuario, $codigo, &$apagados) {
            $apagados = $persistenciaRecuperacao->gastar($usuario->getId(), $codigo);
            return $apagados === 1;
        });
        if ($gastou) {
            return true;
        }
        if ($apagados === null) {
            return null;
        }
        return false;
    }

    /**
     * Cria o token "Manter conectado" e grava o cookie com ele, válido por 30 dias.
     */
    protected static function manterConectado($usuario) {
        $persistencia = new PersistenciaToken();
        $persistencia->removerExpirados();
        $token = $persistencia->criar($usuario->getId(), ModelToken::TIPO_CONECTADO, ModelToken::MINUTOS_CONECTADO);
        if ($token !== null) {
            Cookie::set(self::COOKIE_CONECTADO, $token, ModelToken::MINUTOS_CONECTADO * 60);
        }
    }

    /**
     * Logout: apaga o token "Manter conectado" deste navegador e o cookie.
     */
    protected static function esquecerConectado() {
        $tokenPublico = Cookie::get(self::COOKIE_CONECTADO);
        if ($tokenPublico === null) {
            return;
        }
        $persistencia = new PersistenciaToken();
        $token = $persistencia->getValido($tokenPublico, ModelToken::TIPO_CONECTADO);
        if ($token !== null) {
            $persistencia->delete($token);
        }
        Cookie::remover(self::COOKIE_CONECTADO);
    }

    /**
     * Usuário da sessão, desde que a senha não tenha mudado depois do login (assinatura); senão encerra a sessão.
     */
    private static function carregarUsuarioDaSessao() {
        $id = Sessao::getIdUsuario();
        if ($id === null) {
            return null;
        }
        $persistencia = new PersistenciaUsuario();
        $usuario = $persistencia->getById($id);
        if ($usuario === null && $persistencia->isErro()) {
            self::$erroUsuarioLogado = true;
            return null;
        }
        if ($usuario === null || $usuario->isExcluido() || !$usuario->isAtivo() || !Criptografia::compararToken($usuario->getAssinaturaSessao(), Sessao::getAssinatura())) {
            Sessao::encerrar();
            return null;
        }
        return $usuario;
    }

    /**
     * Sem sessão, mas com o cookie "Manter conectado" válido de um administrador ou cliente: abre a sessão de novo e troca o token.
     * O antigo vale só mais um minuto, para as requisições que o painel faz em paralelo não perderem o login.
     */
    private static function restaurarUsuarioConectado() {
        $tokenPublico = Cookie::get(self::COOKIE_CONECTADO);
        if ($tokenPublico === null) {
            return null;
        }

        $persistenciaToken = new PersistenciaToken();
        $token = $persistenciaToken->getValido($tokenPublico, ModelToken::TIPO_CONECTADO);
        $usuario = null;
        $erro = $persistenciaToken->isErro();
        if ($token !== null) {
            $persistencia = new PersistenciaUsuario();
            $usuario = $persistencia->getById($token->getIdUsuario());
            $erro = $persistencia->isErro();
        }
        if ($usuario === null && $erro) {
            self::$erroUsuarioLogado = true;
            return null;
        }
        if ($usuario === null || $usuario->isExcluido() || !$usuario->isAtivo() || (!$usuario->isAdmin() && !$usuario->isCliente())) {
            Cookie::remover(self::COOKIE_CONECTADO);
            return null;
        }
        if ($usuario->isAdmin() && $usuario->isTotpAtivo()) {
            // Com duas etapas, o cookie sozinho não abre o painel: vira um login pendente e a tela pede o código.
            // O pendente que já existe para o mesmo usuário é mantido, com a contagem de erros.
            if ((int) Sessao::getIdPendente() !== (int) $usuario->getId()) {
                Sessao::iniciarPendente($usuario->getId(), $usuario->getAssinaturaSessao(), true);
            }
            return null;
        }

        Sessao::iniciarUsuario($usuario->getId(), $usuario->getAssinaturaSessao());
        $persistenciaToken->encurtarValidade($token, ModelToken::MINUTOS_TROCA_CONECTADO);
        self::manterConectado($usuario);
        if ($usuario->isCliente()) {
            $controllerCarrinho = new ControllerCarrinho();
            $controllerCarrinho->unirCarrinhoDoCookie($usuario->getId());
        }
        return $usuario;
    }

}
