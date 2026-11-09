<?php

namespace Controller;

use Model\ModelAuditoria;
use Model\ModelUsuario;
use Persistencia\PersistenciaToken;
use Persistencia\PersistenciaUsuario;
use Utils\Cookie;
use Utils\Criptografia;
use Utils\HttpStatus;
use Utils\Sessao;
use Utils\Validate;

/**
 * API de usuários (só administrador): usuário logado, a própria conta (nome e senha) e cadastro de novos usuários.
 * @author Walter Felipe Bachmann
 * @since 19/07/2023
 */
class ControllerUsuario extends ControllerPadrao {

    const TAMANHO_NOME = 100;
    const TAMANHO_EMAIL = 150;
    const MENSAGEM_BLOQUEIO = "Muitas tentativas sem sucesso. Aguarde 15 minutos e tente novamente.";
    const MENSAGEM_EMAIL_DUPLICADO = "Já existe um usuário cadastrado com este e-mail.";

    /**
     * GET: dados do usuário logado.
     */
    public function atual() {
        $this->responderSucesso(self::getUsuarioLogado());
    }

    /**
     * POST: nome, email, senha e tipo (0 admin, 1 cliente; padrão cliente). A senha é gravada com hash.
     */
    public function cadastrar() {
        $nome = $this->getTexto("nome");
        $email = $this->getEmail("email");
        $senha = $this->getRequest()->getParametro("senha");
        if (!is_string($senha)) {
            $senha = null;
        }
        $tipo = $this->getInteiro("tipo");
        if ($tipo === null) {
            $tipo = ModelUsuario::TIPO_CLIENTE;
        }

        $validate = new Validate();
        $validate->required("nome", $nome)->max("nome", $nome, self::TAMANHO_NOME);
        $validate->required("email", $email)->email("email", $email)->max("email", $email, self::TAMANHO_EMAIL);
        $validate->required("senha", $senha)->password("senha", $senha);
        if ($tipo !== ModelUsuario::TIPO_ADMIN && $tipo !== ModelUsuario::TIPO_CLIENTE) {
            $validate->addError("tipo", "Tipo de usuário inválido.");
        }

        $persistencia = new PersistenciaUsuario();
        if ($email !== null) {
            $existente = $persistencia->getByEmail($email);
            if ($existente === null && $persistencia->isErro()) {
                $this->responderErroInterno();
                return;
            }
            if ($existente !== null) {
                $validate->addError("email", self::MENSAGEM_EMAIL_DUPLICADO);
            }
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $usuario = new ModelUsuario();
        $usuario->setNome($nome);
        $usuario->setEmail($email);
        $usuario->setSenha(Criptografia::gerarHash($senha));
        $usuario->setTipo($tipo);
        $gravou = $this->emTransacao(function () use ($persistencia, $usuario) {
            return $persistencia->insere($usuario) !== null
                && $this->auditar(ModelAuditoria::USUARIO_CADASTRO, ModelAuditoria::ENTIDADE_USUARIO, $usuario->getId(), null, $usuario->getRecorteAuditoria());
        });
        if (!$gravou) {
            if ($persistencia->isDuplicidade()) {
                $validate->addError("email", self::MENSAGEM_EMAIL_DUPLICADO);
                $this->responderErroValidacao($validate);
                return;
            }
            $this->responderErro("Não foi possível cadastrar o usuário. Tente novamente.", HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }
        $this->responderCriado($usuario);
    }

    /**
     * POST (campo nome): altera o nome do usuário logado.
     */
    public function alterarNome() {
        $nome = $this->getTexto("nome");
        $validate = new Validate();
        $validate->required("nome", $nome)->max("nome", $nome, self::TAMANHO_NOME);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $usuario = self::getUsuarioLogado();
        $antes = $usuario->getRecorteAuditoria();
        $usuario->setNome($nome);
        $persistencia = new PersistenciaUsuario();
        $gravou = $this->emTransacao(function () use ($persistencia, $usuario, $antes) {
            return $persistencia->altera($usuario)
                && $this->auditarAlteracao(ModelAuditoria::USUARIO_NOME, ModelAuditoria::ENTIDADE_USUARIO, $usuario->getId(), $antes, $usuario->getRecorteAuditoria());
        });
        if (!$gravou) {
            $this->responderErro("Não foi possível alterar o nome. Tente novamente.", HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }
        $this->responderSucesso($usuario);
    }

    /**
     * POST (campos senha_atual, senha e confirmacao): troca a senha do usuário logado.
     * Desconecta os outros navegadores (sessões e "Manter conectado") e mantém este logado.
     */
    public function alterarSenha() {
        $senhaAtual = $this->getRequest()->getParametro("senha_atual");
        $senha = $this->getRequest()->getParametro("senha");
        $confirmacao = $this->getRequest()->getParametro("confirmacao");
        $usuario = self::getUsuarioLogado();

        // A senha atual segue o mesmo limite de falhas do login (e conta para ele): sessão roubada não testa senhas à vontade.
        $tentativa = $this->registrarTentativa($usuario->getEmail());
        if ($tentativa === null) {
            $this->responderErroInterno();
            return;
        }
        $validate = new Validate();
        if ($this->isTentativaBloqueada($tentativa)) {
            $validate->addError("senha_atual", self::MENSAGEM_BLOQUEIO);
            $this->responderErroValidacao($validate);
            return;
        }
        if (!is_string($senhaAtual) || !Criptografia::verificarSenha($senhaAtual, $usuario->getSenha())) {
            $validate->addError("senha_atual", "A senha atual não confere.");
        } else {
            $this->confirmarTentativa($tentativa);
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
        $gravou = $this->emTransacao(function () use ($persistencia, $usuario) {
            return $persistencia->altera($usuario)
                && $this->auditar(ModelAuditoria::USUARIO_SENHA, ModelAuditoria::ENTIDADE_USUARIO, $usuario->getId(), null, ModelUsuario::getRecorteSenhaAuditoria());
        });
        if (!$gravou) {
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

}
