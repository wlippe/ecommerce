<?php

namespace Controller;

use Model\ModelLogin;
use Model\ModelToken;
use Model\ModelUsuario;
use Persistencia\PersistenciaLoja;
use Persistencia\PersistenciaToken;
use Persistencia\PersistenciaUsuario;
use Utils\Ambiente;
use Utils\Criptografia;
use Utils\HttpStatus;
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
    const ROTA_RECUPERAR = "/conta/recuperar-senha";
    const ROTA_INICIO = "/";
    const TAMANHO_VOLTAR = 300;
    // Destinos que o ?voltar= nunca aceita: painel, API e as próprias telas de acesso.
    const VOLTAR_PROIBIDOS = ["/admin", "/api", "/conta/entrar", "/conta/cadastro", "/conta/sair", "/conta/verificar", "/conta/recuperar-senha", "/conta/redefinir-senha"];
    const ERROS_CADASTRO = ["nome" => "nome", "email" => "email", "senha" => "senha", "confirmacao" => "senha"];
    const ASSUNTO_VERIFICACAO = "Confirme seu e-mail";
    const ASSUNTO_CONTA_EXISTENTE = "Tentativa de cadastro com seu e-mail";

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
     * POST: encerra a sessão e o "Manter conectado" deste navegador; o carrinho (cookie próprio) continua.
     */
    public function sair() {
        self::esquecerConectado();
        Sessao::encerrar();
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
