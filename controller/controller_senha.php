<?php

namespace Controller;

use Model\ModelLogin;
use Model\ModelToken;
use Persistencia\PersistenciaLoja;
use Persistencia\PersistenciaToken;
use Persistencia\PersistenciaUsuario;
use Utils\Ambiente;
use Utils\Criptografia;
use Utils\Mail;
use Utils\Validate;

use const URL_SITE;

/**
 * Recuperação de senha (POST nativo dos formulários, com redirecionamento): envia o link por e-mail e redefine a senha.
 * Atende o painel (/admin/...) e a conta do cliente na loja (/conta/...); o link do e-mail leva à tela do tipo do usuário.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ControllerSenha extends ControllerPadrao {

    const ROTA_RECUPERAR_ENVIADO = "/admin/recuperar-senha?enviado=1";
    const ROTA_RECUPERAR_LINK_INVALIDO = "/admin/recuperar-senha?erro=link";
    const ROTA_REDEFINIR = "/admin/redefinir-senha";
    const ROTA_LOGIN_SENHA_REDEFINIDA = "/admin/login?senha=redefinida";
    const ROTA_CONTA_RECUPERAR_ENVIADO = "/conta/recuperar-senha?enviado=1";
    const ROTA_CONTA_RECUPERAR_LINK_INVALIDO = "/conta/recuperar-senha?erro=link";
    const ROTA_CONTA_REDEFINIR = "/conta/redefinir-senha";
    const ROTA_CONTA_ENTRAR_SENHA_REDEFINIDA = "/conta/entrar?senha=redefinida";
    const ASSUNTO_EMAIL = "Redefinição de senha";

    /**
     * POST do painel (campo email): pede o link de redefinição; ver processarRecuperacao.
     */
    public function recuperar() {
        $this->processarRecuperacao(self::ROTA_RECUPERAR_ENVIADO);
    }

    /**
     * POST da loja (campo email): o mesmo pedido, voltando para a tela da conta.
     */
    public function recuperarConta() {
        $this->processarRecuperacao(self::ROTA_CONTA_RECUPERAR_ENVIADO);
    }

    /**
     * POST do painel (campos token, senha e confirmacao): troca a senha; ver processarRedefinicao.
     */
    public function redefinir() {
        $this->processarRedefinicao(self::ROTA_REDEFINIR, self::ROTA_RECUPERAR_LINK_INVALIDO, self::ROTA_LOGIN_SENHA_REDEFINIDA);
    }

    /**
     * POST da loja (campos token, senha e confirmacao): a mesma troca, voltando para as telas da conta.
     */
    public function redefinirConta() {
        $this->processarRedefinicao(self::ROTA_CONTA_REDEFINIR, self::ROTA_CONTA_RECUPERAR_LINK_INVALIDO, self::ROTA_CONTA_ENTRAR_SENHA_REDEFINIDA);
    }

    /**
     * Envia o link de redefinição se o e-mail existir e o IP estiver dentro do limite (10 por hora).
     * A resposta é sempre a mesma e, no PHP-FPM, sai antes do envio, para nem o tempo revelar quais e-mails estão cadastrados.
     */
    private function processarRecuperacao($rotaEnviado) {
        $email = $this->getEmail("email");
        $validate = new Validate();
        $validate->required("email", $email)->email("email", $email);
        $this->redirecionar($rotaEnviado);
        if (!$validate->check()) {
            return;
        }
        Ambiente::encerrarResposta();
        // O pedido fica no histórico (e-mail e IP) antes de contar; bloqueado ou com erro no banco, só não envia.
        $tentativa = $this->registrarTentativa($email, ModelLogin::TIPO_RECUPERACAO);
        if ($tentativa === null || $this->isRecuperacaoBloqueada($tentativa)) {
            return;
        }
        $this->enviarLink($email);
    }

    /**
     * Troca a senha e apaga todos os tokens do usuário, o que desconecta os navegadores lembrados;
     * a assinatura nova derruba as sessões abertas.
     */
    private function processarRedefinicao($rotaRedefinir, $rotaLinkInvalido, $rotaSucesso) {
        $tokenPublico = $this->getTexto("token");
        $persistenciaToken = new PersistenciaToken();
        $token = $persistenciaToken->getValido($tokenPublico, ModelToken::TIPO_SENHA);
        $persistencia = new PersistenciaUsuario();
        $usuario = null;
        if ($token !== null) {
            $usuario = $persistencia->getById($token->getIdUsuario());
        }
        if ($usuario === null) {
            $this->redirecionar($rotaLinkInvalido);
            return;
        }

        $senha = $this->getRequest()->getParametro("senha");
        $confirmacao = $this->getRequest()->getParametro("confirmacao");
        $validate = new Validate();
        $validate->required("senha", $senha)->password("senha", $senha);
        if (!is_string($senha) || $senha !== $confirmacao) {
            $validate->addError("confirmacao", "As senhas não conferem.");
        }
        if (!$validate->check()) {
            $this->redirecionar($rotaRedefinir . "?token=" . $tokenPublico . "&erro=senha");
            return;
        }

        $usuario->setSenha(Criptografia::gerarHash($senha));
        if (!$persistencia->definirSenha($usuario->getId(), $usuario->getSenha())) {
            $this->redirecionar($rotaRedefinir . "?token=" . $tokenPublico . "&erro=falha");
            return;
        }
        $persistenciaToken->removerPorUsuario($usuario->getId());
        $this->redirecionar($rotaSucesso);
    }

    /**
     * Gera o token (um link válido por vez, no máximo um envio a cada 5 minutos) e manda o e-mail.
     * O link leva à tela do tipo do usuário: painel para o administrador, conta da loja para o cliente.
     */
    private function enviarLink($email) {
        $persistencia = new PersistenciaUsuario();
        $usuario = $persistencia->getByEmail($email);
        if ($usuario === null) {
            return;
        }

        $persistenciaToken = new PersistenciaToken();
        if ($persistenciaToken->isCriadoRecentemente($usuario->getId(), ModelToken::TIPO_SENHA, ModelToken::MINUTOS_REENVIO_SENHA)) {
            return;
        }
        $persistenciaToken->removerExpirados();
        $persistenciaToken->removerPorUsuarioTipo($usuario->getId(), ModelToken::TIPO_SENHA);
        $token = $persistenciaToken->criar($usuario->getId(), ModelToken::TIPO_SENHA, ModelToken::MINUTOS_SENHA);
        if ($token === null) {
            return;
        }

        $rota = self::ROTA_CONTA_REDEFINIR;
        $local = "da sua conta na";
        if ($usuario->isAdmin()) {
            $rota = self::ROTA_REDEFINIR;
            $local = "do painel da";
        }
        $mail = new Mail();
        $mail->setPara($usuario->getEmail());
        $mail->setAssunto(self::ASSUNTO_EMAIL);
        $mail->setMensagem($this->montarMensagem($usuario->getNome(), $local, URL_SITE . $rota . "?token=" . $token));
        $mail->enviar();
    }

    /** Monta o texto do e-mail de redefinição de senha, com o link e a validade. */
    private function montarMensagem($nome, $local, $link) {
        $persistenciaLoja = new PersistenciaLoja();
        $loja = $persistenciaLoja->getAtualOuPadrao();
        return "Olá, $nome.\n\n"
            . "Recebemos um pedido para redefinir a senha $local " . $loja->getNome() . ". "
            . "Para criar uma nova senha, acesse o link abaixo em até " . ModelToken::MINUTOS_SENHA . " minutos:\n\n"
            . "$link\n\n"
            . "Se você não fez esse pedido, ignore este e-mail: a sua senha continua a mesma.\n";
    }

}
