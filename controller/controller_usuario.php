<?php

namespace Controller;

use Model\ModelAuditoria;
use Model\ModelAutenticador;
use Model\ModelRecuperacao;
use Model\ModelToken;
use Model\ModelUsuario;
use Persistencia\PersistenciaLoja;
use Persistencia\PersistenciaRecuperacao;
use Persistencia\PersistenciaToken;
use Persistencia\PersistenciaUsuario;
use Utils\Cookie;
use Utils\Criptografia;
use Utils\DateUtils;
use Utils\HttpStatus;
use Utils\Log;
use Utils\Sessao;
use Utils\Totp;
use Utils\Validate;

/**
 * API de usuários (só administrador): usuário logado, a própria conta (nome, senha e verificação em duas etapas) e
 * cadastro de novos usuários.
 * @author Walter Felipe Bachmann
 * @since 19/07/2023
 */
class ControllerUsuario extends ControllerPadrao {

    const TAMANHO_NOME = 100;
    const TAMANHO_EMAIL = 150;
    const MENSAGEM_BLOQUEIO = "Muitas tentativas sem sucesso. Aguarde 15 minutos e tente novamente.";
    const MENSAGEM_EMAIL_DUPLICADO = "Já existe um usuário cadastrado com este e-mail.";
    const MENSAGEM_DUAS_ETAPAS_ATIVA = "A verificação em duas etapas já está ativa.";
    const MENSAGEM_DUAS_ETAPAS_INATIVA = "A verificação em duas etapas não está ativa.";

    // Tentativa da ação atual na tabela login (registrada por isTentativaLiberada).
    private $tentativa = null;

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

    /**
     * POST: começa a ativação das duas etapas. Gera o segredo provisório (fica só na sessão, cifrado) e devolve o segredo
     * agrupado e o endereço do QR Code; nada é gravado no banco até o código ser confirmado em ativarDuasEtapas.
     */
    public function iniciarDuasEtapas() {
        $usuario = self::getUsuarioLogado();
        if ($usuario->isTotpAtivo()) {
            $this->responderErro(self::MENSAGEM_DUAS_ETAPAS_ATIVA, HttpStatus::UNPROCESSABLE_ENTITY);
            return;
        }
        if (!Totp::isChaveConfigurada()) {
            Log::erro("Ativação das duas etapas indisponível: CHAVE_TOTP ausente ou inválida no config.php (ou extensão sodium inativa).");
            $this->responderErroInterno();
            return;
        }
        $segredo = Totp::gerarSegredo();
        $cifrado = Totp::cifrar($segredo);
        if ($cifrado === null) {
            Log::erro("Ativação das duas etapas: não foi possível cifrar o segredo provisório.");
            $this->responderErroInterno();
            return;
        }
        Sessao::set(Sessao::CHAVE_TOTP_PROVISORIO, $cifrado);

        $persistenciaLoja = new PersistenciaLoja();
        $loja = $persistenciaLoja->getAtualOuPadrao();
        $autenticador = new ModelAutenticador();
        $autenticador->setSegredo(Totp::agrupar($segredo));
        $autenticador->setUri(Totp::montarUri($loja->getNome(), $usuario->getEmail(), $segredo));
        $this->responderSucesso($autenticador);
    }

    /**
     * POST (campo codigo): confirma o código do aplicativo com o segredo provisório e ativa as duas etapas. Grava o segredo
     * cifrado, os 10 códigos de recuperação (só o hash) e a auditoria; apaga os "Manter conectado" e atualiza a assinatura
     * desta sessão (os outros navegadores caem). Devolve os códigos de recuperação, que não aparecem de novo.
     */
    public function ativarDuasEtapas() {
        $usuario = self::getUsuarioLogado();
        if ($usuario->isTotpAtivo()) {
            $this->responderErro(self::MENSAGEM_DUAS_ETAPAS_ATIVA, HttpStatus::UNPROCESSABLE_ENTITY);
            return;
        }
        $cifrado = Sessao::get(Sessao::CHAVE_TOTP_PROVISORIO);
        if ($cifrado === null) {
            $this->responderErro("Comece a ativação novamente.", HttpStatus::UNPROCESSABLE_ENTITY);
            return;
        }
        if (!$this->isTentativaLiberada($usuario, "codigo")) {
            return;
        }
        $segredo = Totp::decifrar($cifrado);
        if ($segredo === null) {
            Log::erro("Ativação das duas etapas: segredo provisório não pôde ser decifrado (CHAVE_TOTP ausente ou diferente).");
            $this->responderErroInterno();
            return;
        }
        $codigo = preg_replace("/\\s+/", "", (string) $this->getTexto("codigo"));
        $passo = Totp::conferirCodigo($segredo, $codigo, null);
        if ($passo === null) {
            $this->responderCodigoIncorreto();
            return;
        }
        $this->confirmarTentativa($this->tentativa);

        $codigos = ModelRecuperacao::gerarCodigos();
        $usuario->setTotpSegredo($cifrado);
        $usuario->setTotpAtivoEm(DateUtils::currentDateTime());
        $usuario->setTotpPasso($passo);
        $persistencia = new PersistenciaUsuario();
        $persistenciaRecuperacao = new PersistenciaRecuperacao();
        $persistenciaToken = new PersistenciaToken();
        $gravou = $this->emTransacao(function () use ($persistencia, $persistenciaRecuperacao, $persistenciaToken, $usuario, $codigos) {
            return $persistencia->ativarTotp($usuario)
                && $persistenciaRecuperacao->substituir($usuario->getId(), $codigos)
                && $persistenciaToken->removerPorUsuarioTipo($usuario->getId(), ModelToken::TIPO_CONECTADO)
                && $this->auditar(ModelAuditoria::USUARIO_2FA_ATIVAR, ModelAuditoria::ENTIDADE_USUARIO, $usuario->getId(),
                    ModelUsuario::getRecorteDuasEtapasAuditoria(false), ModelUsuario::getRecorteDuasEtapasAuditoria(true));
        });
        if (!$gravou) {
            $this->responderErro("Não foi possível ativar a verificação em duas etapas. Tente novamente.", HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }
        Sessao::remover(Sessao::CHAVE_TOTP_PROVISORIO);
        $this->renovarSessao($usuario);
        $this->responderSucesso($codigos);
    }

    /**
     * POST (campo codigo, só do aplicativo): troca os códigos de recuperação por 10 novos e devolve os novos uma vez.
     */
    public function gerarCodigos() {
        $usuario = self::getUsuarioLogado();
        if (!$usuario->isTotpAtivo()) {
            $this->responderErro(self::MENSAGEM_DUAS_ETAPAS_INATIVA, HttpStatus::UNPROCESSABLE_ENTITY);
            return;
        }
        if (!$this->isTentativaLiberada($usuario, "codigo")) {
            return;
        }
        $confere = $this->conferirSegundoFator($usuario, $this->getTexto("codigo"), false);
        if ($confere === null) {
            $this->responderErroInterno();
            return;
        }
        if ($confere === false) {
            $this->responderCodigoIncorreto();
            return;
        }
        $this->confirmarTentativa($this->tentativa);

        $codigos = ModelRecuperacao::gerarCodigos();
        $persistenciaRecuperacao = new PersistenciaRecuperacao();
        $gravou = $this->emTransacao(function () use ($persistenciaRecuperacao, $usuario, $codigos) {
            return $persistenciaRecuperacao->substituir($usuario->getId(), $codigos)
                && $this->auditar(ModelAuditoria::USUARIO_2FA_CODIGOS, ModelAuditoria::ENTIDADE_USUARIO, $usuario->getId(),
                    null, ModelRecuperacao::getRecorteAuditoria());
        });
        if (!$gravou) {
            $this->responderErro("Não foi possível gerar os códigos. Tente novamente.", HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }
        $this->responderSucesso($codigos);
    }

    /**
     * POST (campos senha_atual e codigo: do aplicativo ou de recuperação): desativa as duas etapas, apaga o segredo, os códigos
     * de recuperação e os "Manter conectado", e atualiza a assinatura desta sessão (os outros navegadores caem).
     */
    public function desativarDuasEtapas() {
        $usuario = self::getUsuarioLogado();
        if (!$usuario->isTotpAtivo()) {
            $this->responderErro(self::MENSAGEM_DUAS_ETAPAS_INATIVA, HttpStatus::UNPROCESSABLE_ENTITY);
            return;
        }
        if (!$this->isTentativaLiberada($usuario, "senha_atual")) {
            return;
        }
        $senhaAtual = $this->getRequest()->getParametro("senha_atual");
        if (!is_string($senhaAtual) || !Criptografia::verificarSenha($senhaAtual, $usuario->getSenha())) {
            $validate = new Validate();
            $validate->addError("senha_atual", "A senha atual não confere.");
            $this->responderErroValidacao($validate);
            return;
        }
        // O código só é conferido com a senha certa, para um código de recuperação não ser gasto à toa.
        $confere = $this->conferirSegundoFator($usuario, $this->getTexto("codigo"), true);
        if ($confere === null) {
            $this->responderErroInterno();
            return;
        }
        if ($confere === false) {
            $this->responderCodigoIncorreto();
            return;
        }
        $this->confirmarTentativa($this->tentativa);

        $persistencia = new PersistenciaUsuario();
        $persistenciaRecuperacao = new PersistenciaRecuperacao();
        $persistenciaToken = new PersistenciaToken();
        $gravou = $this->emTransacao(function () use ($persistencia, $persistenciaRecuperacao, $persistenciaToken, $usuario) {
            return $persistencia->desativarTotp($usuario->getId())
                && $persistenciaRecuperacao->removerPorUsuario($usuario->getId())
                && $persistenciaToken->removerPorUsuarioTipo($usuario->getId(), ModelToken::TIPO_CONECTADO)
                && $this->auditar(ModelAuditoria::USUARIO_2FA_DESATIVAR, ModelAuditoria::ENTIDADE_USUARIO, $usuario->getId(),
                    ModelUsuario::getRecorteDuasEtapasAuditoria(true), ModelUsuario::getRecorteDuasEtapasAuditoria(false));
        });
        if (!$gravou) {
            $this->responderErro("Não foi possível desativar a verificação em duas etapas. Tente novamente.", HttpStatus::INTERNAL_SERVER_ERROR);
            return;
        }
        $usuario->setTotpSegredo(null);
        $usuario->setTotpAtivoEm(null);
        $usuario->setTotpPasso(null);
        $this->renovarSessao($usuario);
        $this->responderSucesso($usuario);
    }

    /**
     * Registra a tentativa (senha ou código) com o mesmo limite de falhas do login, guardando-a em $this->tentativa.
     * Se não puder seguir (erro no banco ou bloqueio), já responde e devolve false; o bloqueio aparece no $campo.
     */
    private function isTentativaLiberada($usuario, $campo) {
        $this->tentativa = $this->registrarTentativa($usuario->getEmail());
        if ($this->tentativa === null) {
            $this->responderErroInterno();
            return false;
        }
        if ($this->isTentativaBloqueada($this->tentativa)) {
            $validate = new Validate();
            $validate->addError($campo, self::MENSAGEM_BLOQUEIO);
            $this->responderErroValidacao($validate);
            return false;
        }
        return true;
    }

    private function responderCodigoIncorreto() {
        $validate = new Validate();
        $validate->addError("codigo", "O código não confere. Confira o horário do celular e use um código novo.");
        $this->responderErroValidacao($validate);
    }

    /**
     * Após ativar ou desativar as duas etapas (os "Manter conectado" já foram apagados): esta sessão fica com a assinatura
     * nova e o cookie deste navegador, que não vale mais, é removido.
     */
    private function renovarSessao($usuario) {
        Sessao::atualizarAssinatura($usuario->getAssinaturaSessao());
        if (Cookie::get(self::COOKIE_CONECTADO) !== null) {
            Cookie::remover(self::COOKIE_CONECTADO);
        }
    }

}
