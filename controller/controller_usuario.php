<?php

namespace Controller;

use Model\ModelAuditoria;
use Model\ModelAutenticador;
use Model\ModelRecuperacao;
use Model\ModelToken;
use Model\ModelUsuario;
use Persistencia\PersistenciaFuncionalidade;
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
 * API de usuários (só administrador): usuário logado, a própria conta (nome, senha e verificação em duas etapas) e, só para o
 * Dono, a lista dos administradores, o cadastro e as trocas de papel e de situação (ativo).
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
    const MENSAGEM_NAO_ENCONTRADO = "Usuário não encontrado.";
    const MENSAGEM_SEM_DONO = "A loja precisa ter pelo menos um Dono ativo.";
    const ERRO_NAO_ENCONTRADO = 1;
    const ERRO_SEM_DONO = 2;

    // Tentativa da ação atual na tabela login (registrada por isTentativaLiberada).
    private $tentativa = null;

    /**
     * GET: dados do usuário logado, com as funcionalidades efetivas (F03) para o painel esconder o que está desligado.
     */
    public function atual() {
        $usuario = self::getUsuarioLogado();
        $persistencia = new PersistenciaFuncionalidade();
        $usuario->setFuncionalidades($persistencia->getChavesAtivas());
        $this->responderSucesso($usuario);
    }

    /**
     * POST (só o Dono): nome, email, senha, tipo (0 admin, 1 cliente; padrão cliente) e papel (1 Dono, 2 Operador; obrigatório para
     * o administrador, ignorado para o cliente). A senha é gravada com hash.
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
        $papel = $this->getInteiro("papel");
        if ($tipo !== ModelUsuario::TIPO_ADMIN) {
            $papel = null;
        }

        $validate = new Validate();
        $validate->required("nome", $nome)->max("nome", $nome, self::TAMANHO_NOME);
        $validate->required("email", $email)->email("email", $email)->max("email", $email, self::TAMANHO_EMAIL);
        $validate->required("senha", $senha)->password("senha", $senha);
        if ($tipo !== ModelUsuario::TIPO_ADMIN && $tipo !== ModelUsuario::TIPO_CLIENTE) {
            $validate->addError("tipo", "Tipo de usuário inválido.");
        }
        if ($tipo === ModelUsuario::TIPO_ADMIN && !ModelUsuario::isPapelValido($papel)) {
            $validate->addError("papel", "Escolha o papel do usuário.");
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
        $usuario->setPapel($papel);
        $gravou = $this->emTransacao(function () use ($persistencia, $usuario, $papel) {
            if ($persistencia->insere($usuario) === null) {
                return false;
            }
            if ($papel !== null && !$persistencia->definirPapel($usuario->getId(), $papel)) {
                return false;
            }
            return $this->auditar(ModelAuditoria::USUARIO_CADASTRO, ModelAuditoria::ENTIDADE_USUARIO, $usuario->getId(), null, $usuario->getRecorteAuditoria());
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
     * GET (só o Dono): os administradores paginados no servidor (pagina, por_pagina, busca por nome ou e-mail, ordem e direcao:
     * ver lerPagina). Clientes nunca entram na lista.
     */
    public function listar() {
        $pagina = $this->lerPagina(PersistenciaUsuario::ORDENS_ADMINISTRADORES);
        if ($pagina === null) {
            return;
        }
        $persistencia = new PersistenciaUsuario();
        $usuarios = $persistencia->getPaginaAdministradores($pagina);
        if ($usuarios === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderPagina($usuarios, $pagina);
    }

    /**
     * POST (só o Dono): id e ativo (sim/não). Desativar apaga os "Manter conectado" do usuário e derruba as sessões abertas dele
     * (a próxima requisição já é recusada). Ninguém desativa a si mesmo e o último Dono ativo não pode ser desativado (422).
     */
    public function ativar() {
        $id = $this->getInteiro("id");
        $ativo = $this->getBooleano("ativo");
        $validate = new Validate();
        $validate->required("id", $id)->required("ativo", $ativo);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }
        if (!$ativo && (int) $id === (int) $this->getIdUsuarioLogado()) {
            $validate->addError("id", "Você não pode desativar a si mesmo.");
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaUsuario();
        $erro = null;
        $gravou = $this->emTransacao(function () use ($persistencia, $id, $ativo, &$erro) {
            $donos = $persistencia->bloquearDonosAtivos();
            if ($donos === null) {
                return false;
            }
            $alvo = $persistencia->bloquearPorId($id);
            if ($alvo === null || !$alvo->isAdmin() || $alvo->isExcluido()) {
                $erro = self::ERRO_NAO_ENCONTRADO;
                return false;
            }
            if (!$ativo && $alvo->isAtivo() && $alvo->isDono() && count($donos) <= 1) {
                $erro = self::ERRO_SEM_DONO;
                return false;
            }
            $antes = $alvo->getRecorteAtivoAuditoria();
            $alvo->setAtivo((int) $ativo);
            if (!$persistencia->definirAtivo($id, $ativo)) {
                return false;
            }
            if (!$ativo) {
                $persistenciaToken = new PersistenciaToken();
                if (!$persistenciaToken->removerPorUsuario($id)) {
                    return false;
                }
            }
            return $this->auditarAlteracao(ModelAuditoria::USUARIO_ATIVO, ModelAuditoria::ENTIDADE_USUARIO, $id, $antes, $alvo->getRecorteAtivoAuditoria());
        });
        $this->responderTroca($gravou, $erro, $persistencia, $id);
    }

    /**
     * POST (só o Dono): id e papel (1 Dono, 2 Operador). Ninguém altera o próprio papel e o último Dono ativo não pode ser
     * rebaixado (422).
     */
    public function papel() {
        $id = $this->getInteiro("id");
        $papel = $this->getInteiro("papel");
        $validate = new Validate();
        $validate->required("id", $id);
        if (!ModelUsuario::isPapelValido($papel)) {
            $validate->addError("papel", "Escolha o papel do usuário.");
        }
        if ($id !== null && $id === (int) $this->getIdUsuarioLogado()) {
            $validate->addError("id", "Você não pode alterar o seu próprio papel.");
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaUsuario();
        $erro = null;
        $gravou = $this->emTransacao(function () use ($persistencia, $id, $papel, &$erro) {
            $donos = $persistencia->bloquearDonosAtivos();
            if ($donos === null) {
                return false;
            }
            $alvo = $persistencia->bloquearPorId($id);
            if ($alvo === null || !$alvo->isAdmin() || $alvo->isExcluido()) {
                $erro = self::ERRO_NAO_ENCONTRADO;
                return false;
            }
            if ($papel !== ModelUsuario::PAPEL_DONO && $alvo->isAtivo() && $alvo->isDono() && count($donos) <= 1) {
                $erro = self::ERRO_SEM_DONO;
                return false;
            }
            $antes = $alvo->getRecortePapelAuditoria();
            $alvo->setPapel($papel);
            if (!$persistencia->definirPapel($id, $papel)) {
                return false;
            }
            return $this->auditarAlteracao(ModelAuditoria::USUARIO_PAPEL, ModelAuditoria::ENTIDADE_USUARIO, $id, $antes, $alvo->getRecortePapelAuditoria());
        });
        $this->responderTroca($gravou, $erro, $persistencia, $id);
    }

    /**
     * Resposta de ativar e papel: o usuário relido, 404 se não existe, 422 se sobraria sem Dono ou 500.
     */
    private function responderTroca($gravou, $erro, $persistencia, $id) {
        if (!$gravou) {
            if ($erro === self::ERRO_NAO_ENCONTRADO) {
                $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
                return;
            }
            if ($erro === self::ERRO_SEM_DONO) {
                $validate = new Validate();
                $validate->addError("id", self::MENSAGEM_SEM_DONO);
                $this->responderErroValidacao($validate);
                return;
            }
            $this->responderErroInterno();
            return;
        }
        $usuario = $persistencia->getById($id);
        if ($usuario === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($usuario);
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
            return $persistencia->definirNome($usuario->getId(), $usuario->getNome())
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
            return $persistencia->definirSenha($usuario->getId(), $usuario->getSenha())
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
     * POST (codigo): confirma o código do aplicativo com o segredo provisório e ativa as duas etapas (segredo cifrado, 10 códigos de recuperação em hash, auditoria).
     * Apaga os "Manter conectado", atualiza a assinatura desta sessão e devolve os códigos, que não aparecem de novo.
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

    /** Responde 422 no campo codigo quando o código das duas etapas não confere. */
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
