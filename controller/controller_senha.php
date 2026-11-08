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
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ControllerSenha extends ControllerPadrao {

    const ROTA_RECUPERAR_ENVIADO = "/admin/recuperar-senha?enviado=1";
    const ROTA_RECUPERAR_LINK_INVALIDO = "/admin/recuperar-senha?erro=link";
    const ROTA_REDEFINIR = "/admin/redefinir-senha";
    const ROTA_LOGIN_SENHA_REDEFINIDA = "/admin/login?senha=redefinida";
    const ASSUNTO_EMAIL = "Redefinição de senha";

    /**
     * POST (campo email): envia o link de redefinição se o e-mail existir e o IP estiver dentro do limite (10 por hora).
     * A resposta é sempre a mesma e, no PHP-FPM, sai antes do envio, para nem o tempo revelar quais e-mails estão cadastrados.
     */
    public function recuperar() {
        $email = $this->getEmail("email");
        $validate = new Validate();
        $validate->required("email", $email)->email("email", $email);
        $this->redirecionar(self::ROTA_RECUPERAR_ENVIADO);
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
     * POST (campos token, senha e confirmacao): troca a senha e apaga todos os tokens do usuário,
     * o que desconecta os navegadores lembrados; a assinatura nova derruba as sessões abertas.
     */
    public function redefinir() {
        $tokenPublico = $this->getTexto("token");
        $persistenciaToken = new PersistenciaToken();
        $token = $persistenciaToken->getValido($tokenPublico, ModelToken::TIPO_SENHA);
        $usuario = null;
        if ($token !== null) {
            $persistencia = new PersistenciaUsuario();
            $usuario = $persistencia->getById($token->getIdUsuario());
        }
        if ($usuario === null) {
            $this->redirecionar(self::ROTA_RECUPERAR_LINK_INVALIDO);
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
            $this->redirecionar(self::ROTA_REDEFINIR . "?token=" . $tokenPublico . "&erro=senha");
            return;
        }

        $usuario->setSenha(Criptografia::gerarHash($senha));
        if (!$persistencia->altera($usuario)) {
            $this->redirecionar(self::ROTA_REDEFINIR . "?token=" . $tokenPublico . "&erro=falha");
            return;
        }
        $persistenciaToken->removerPorUsuario($usuario->getId());
        $this->redirecionar(self::ROTA_LOGIN_SENHA_REDEFINIDA);
    }

    /**
     * Gera o token (um link válido por vez, no máximo um envio a cada 5 minutos) e manda o e-mail.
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

        $mail = new Mail();
        $mail->setPara($usuario->getEmail());
        $mail->setAssunto(self::ASSUNTO_EMAIL);
        $mail->setMensagem($this->montarMensagem($usuario->getNome(), URL_SITE . self::ROTA_REDEFINIR . "?token=" . $token));
        $mail->enviar();
    }

    private function montarMensagem($nome, $link) {
        $persistenciaLoja = new PersistenciaLoja();
        $loja = $persistenciaLoja->getAtualOuPadrao();
        return "Olá, $nome.\n\n"
            . "Recebemos um pedido para redefinir a sua senha do painel da " . $loja->getNome() . ". "
            . "Para criar uma nova senha, acesse o link abaixo em até " . ModelToken::MINUTOS_SENHA . " minutos:\n\n"
            . "$link\n\n"
            . "Se você não fez esse pedido, ignore este e-mail: a sua senha continua a mesma.\n";
    }

}
