<?php

namespace Persistencia;

use Model\ModelInscricao;
use Model\ModelNotificacao;
use Model\ModelPedido;
use Model\ModelProduto;
use Model\ModelUsuario;
use Utils\Query;

/**
 * Persistência dos usuários.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class PersistenciaUsuario extends PersistenciaPadrao {

    const TROCA_OK = 1;
    const TROCA_NENHUMA = 0;
    const TROCA_DUPLICADO = 2;
    // Ordens da lista de clientes do painel (nome público => coluna ou agregado da consulta).
    const ORDENS_CLIENTES = [
        "nome" => "u.nome",
        "email" => "u.email",
        "criadoEm" => "u.criado_em",
        "pedidos" => "quantidade_pedidos",
        "totalPago" => "total_pago",
        "ultimoPedido" => "ultimo_pedido_em"
    ];

    // Ordens da lista de usuários (administradores) do painel.
    const ORDENS_ADMINISTRADORES = [
        "nome" => "u.nome",
        "email" => "u.email",
        "papel" => "u.papel",
        "ativo" => "u.ativo",
        "criadoEm" => "u.criado_em"
    ];

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelUsuario::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "usuario";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("nome")->notNull();
        $this->addColuna("email")->notNull();
        $this->addColuna("telefone");
        // Só marcarEmailNovo e trocarEmail gravam: o altera nunca desfaz nem refaz um pedido de troca feito em outra requisição.
        $this->addColuna("email_novo", "emailNovo")->somenteLeitura();
        $this->addColuna("senha")->notNull();
        $this->addColuna("tipo")->notNull();
        // Papel e ativo: só o cadastro (definirPapel) e as ações do Dono (definirPapel, definirAtivo) gravam; o altera nunca desfaz uma troca feita em outra requisição.
        $this->addColuna("papel")->somenteLeitura();
        $this->addColuna("ativo")->somenteLeitura();
        // Só o marcarVerificado grava: o altera (nome, senha) nunca desfaz a confirmação feita em outra requisição.
        $this->addColuna("verificado_em", "verificadoEm")->somenteLeitura();
        // Duas etapas: só ativarTotp, desativarTotp e registrarPassoTotp gravam; o altera nunca volta o último passo aceito.
        $this->addColuna("totp_segredo", "totpSegredo")->somenteLeitura();
        $this->addColuna("totp_ativo_em", "totpAtivoEm")->somenteLeitura();
        $this->addColuna("totp_passo", "totpPasso")->somenteLeitura();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        // Só o excluir (anonimização) grava: o altera nunca desfaz a exclusão.
        $this->addColuna("excluido_em", "excluidoEm")->somenteLeitura();
        // Agregados do painel de clientes: vêm da consulta do getPaginaClientes/getClientePainel; não existem na tabela.
        $this->addColuna("quantidade_pedidos", "quantidadePedidos")->somenteLeitura();
        $this->addColuna("total_pago", "totalPago")->somenteLeitura();
        $this->addColuna("ultimo_pedido_em", "ultimoPedidoEm")->somenteLeitura();
        $this->addColuna("quantidade_enderecos", "quantidadeEnderecos")->somenteLeitura();
    }

    /**
     * Grava o segredo cifrado, a data de ativação e o passo do código que confirmou a ativação (todos já no model).
     */
    public function ativarTotp($usuario) {
        $sql = "UPDATE usuario SET totp_segredo = :segredo, totp_ativo_em = :ativo_em, totp_passo = :passo WHERE id = :id";
        $query = new Query();
        $linhas = $query->executeUpdate($sql, [
            ":segredo" => $usuario->getTotpSegredo(),
            ":ativo_em" => $usuario->getTotpAtivoEm(),
            ":passo" => (int) $usuario->getTotpPasso(),
            ":id" => (int) $usuario->getId()
        ]);
        return $linhas === 1;
    }

    /** Zera o segredo e as marcas das duas etapas do usuário; true se gravou. */
    public function desativarTotp($idUsuario) {
        $sql = "UPDATE usuario SET totp_segredo = NULL, totp_ativo_em = NULL, totp_passo = NULL WHERE id = :id";
        $query = new Query();
        return $query->executeUpdate($sql, [":id" => (int) $idUsuario]) === 1;
    }

    /**
     * Guarda o passo do código aceito só se for posterior ao último (num único UPDATE, então duas requisições com o mesmo
     * código não passam juntas). Devolve 1 se gravou, 0 se o passo já foi usado e null se deu erro.
     */
    public function registrarPassoTotp($idUsuario, $passo) {
        $sql = "UPDATE usuario SET totp_passo = :passo WHERE id = :id AND totp_ativo_em IS NOT NULL"
            . " AND (totp_passo IS NULL OR totp_passo < :passo_anterior)";
        $query = new Query();
        return $query->executeUpdate($sql, [
            ":passo" => (int) $passo,
            ":passo_anterior" => (int) $passo,
            ":id" => (int) $idUsuario
        ]);
    }

    /**
     * Busca o usuário pelo e-mail (login e verificação de duplicado).
     */
    public function getByEmail($email) {
        return $this->getModelBySql("SELECT * FROM usuario WHERE email = :email AND excluido_em IS NULL", [":email" => $email]);
    }

    /**
     * Uma página de clientes do painel (só tipo cliente e conta não excluída), com a busca (nome ou e-mail), o filtro opcional
     * de e-mail confirmado ($verificado: true, false ou null) e a ordem da Pagina (padrão: nome). Os agregados dos pedidos vêm
     * numa só consulta (LEFT JOIN + GROUP BY): quantidade de pedidos, total pago (pedido pago, em revisão ou concluído com o
     * pagamento aprovado; estorno pendente ou estornado fora) e a data do último pedido. O total da Pagina é um COUNT à parte;
     * [] se nenhum, null se deu erro.
     */
    public function getPaginaClientes($verificado, $pagina) {
        $pagina->setTotal(0);
        $parametros = [":tipo" => ModelUsuario::TIPO_CLIENTE];
        $where = " WHERE u.tipo = :tipo AND u.excluido_em IS NULL";
        if ($pagina->getBusca() !== null) {
            $where .= " AND (u.nome LIKE :busca1 OR u.email LIKE :busca2)";
            $termo = $this->getTermoLike($pagina->getBusca());
            $parametros[":busca1"] = $termo;
            $parametros[":busca2"] = $termo;
        }
        if ($verificado === true) {
            $where .= " AND u.verificado_em IS NOT NULL";
        }
        if ($verificado === false) {
            $where .= " AND u.verificado_em IS NULL";
        }

        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM usuario u" . $where, $parametros);
        if ($linha === null) {
            return null;
        }
        $pagina->setTotal($linha["total"]);

        $sql = $this->getSqlCliente() . $where . " GROUP BY u.id"
            . $this->getSqlOrdem($pagina, self::ORDENS_CLIENTES, "u.nome, u.id", "u.id")
            . $this->getSqlLimite();
        return $this->getModelsBySql($sql, $parametros + $this->getParametrosLimite($pagina));
    }

    /**
     * Quantos clientes (não excluídos) se cadastraram de $de a $ate (datas "AAAA-MM-DD" válidas, o dia final inclusive, pelo
     * criado_em); null se deu erro.
     */
    public function contarNovos($de, $ate) {
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM usuario WHERE tipo = :tipo AND excluido_em IS NULL"
            . " AND criado_em >= :de AND criado_em < DATE_ADD(:ate, INTERVAL 1 DAY)",
            [":tipo" => ModelUsuario::TIPO_CLIENTE, ":de" => $de, ":ate" => $ate]);
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"];
    }

    /**
     * Um cliente para o detalhe do painel (com os agregados e a quantidade de endereços); null se não existe, é administrador,
     * foi excluído ou deu erro (confira isErro).
     */
    public function getClientePainel($id) {
        $sql = $this->getSqlCliente() . " WHERE u.id = :id AND u.tipo = :tipo AND u.excluido_em IS NULL GROUP BY u.id";
        return $this->getModelBySql($sql, [":id" => (int) $id, ":tipo" => ModelUsuario::TIPO_CLIENTE]);
    }

    /** SQL base do cliente no painel, com os agregados de pedidos e a contagem de endereços. */
    private function getSqlCliente() {
        return "SELECT u.*, COUNT(p.id) AS quantidade_pedidos,"
            . " COALESCE(SUM(CASE WHEN p.pagamento_situacao = " . ModelPedido::PAGAMENTO_APROVADO
            . " AND p.situacao IN (" . ModelPedido::SITUACAO_PAGO . ", " . ModelPedido::SITUACAO_REVISAO . ", " . ModelPedido::SITUACAO_CONCLUIDO . ")"
            . " THEN p.total END), 0) AS total_pago,"
            . " MAX(p.criado_em) AS ultimo_pedido_em,"
            . " (SELECT COUNT(*) FROM endereco e WHERE e.id_usuario = u.id) AS quantidade_enderecos"
            . " FROM usuario u LEFT JOIN pedido p ON p.id_usuario = u.id";
    }

    /**
     * Uma página dos administradores (nunca clientes nem contas excluídas), com a busca (nome ou e-mail) e a ordem da Pagina
     * (padrão: nome). Preenche o total da Pagina com um COUNT à parte; [] se nenhum, null se deu erro.
     */
    public function getPaginaAdministradores($pagina) {
        $pagina->setTotal(0);
        $parametros = [":tipo" => ModelUsuario::TIPO_ADMIN];
        $where = " WHERE u.tipo = :tipo AND u.excluido_em IS NULL";
        if ($pagina->getBusca() !== null) {
            $where .= " AND (u.nome LIKE :busca1 OR u.email LIKE :busca2)";
            $termo = $this->getTermoLike($pagina->getBusca());
            $parametros[":busca1"] = $termo;
            $parametros[":busca2"] = $termo;
        }

        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM usuario u" . $where, $parametros);
        if ($linha === null) {
            return null;
        }
        $pagina->setTotal($linha["total"]);

        $sql = "SELECT u.* FROM usuario u" . $where
            . $this->getSqlOrdem($pagina, self::ORDENS_ADMINISTRADORES, "u.nome, u.id", "u.id")
            . $this->getSqlLimite();
        return $this->getModelsBySql($sql, $parametros + $this->getParametrosLimite($pagina));
    }

    /**
     * Os Donos ativos, travando as linhas (FOR UPDATE, id crescente) dentro da transação: quem tira um Dono confere aqui que
     * sobra outro, e dois pedidos juntos não deixam a loja sem Dono; [] se nenhum, null se deu erro.
     */
    public function bloquearDonosAtivos() {
        $sql = "SELECT * FROM usuario WHERE tipo = :tipo AND papel = :papel AND ativo = 1 AND excluido_em IS NULL ORDER BY id FOR UPDATE";
        return $this->getModelsBySql($sql, [":tipo" => ModelUsuario::TIPO_ADMIN, ":papel" => ModelUsuario::PAPEL_DONO]);
    }

    /**
     * Grava o papel do administrador (só tipo admin); true se achou a linha, false se não ou se deu erro.
     */
    public function definirPapel($id, $papel) {
        $sql = "UPDATE usuario SET papel = :papel WHERE id = :id AND tipo = :tipo";
        $query = new Query();
        $linhas = $query->executeUpdate($sql, [":papel" => (int) $papel, ":id" => (int) $id, ":tipo" => ModelUsuario::TIPO_ADMIN]);
        return $linhas === 1;
    }

    /**
     * Ativa ou desativa o administrador (só tipo admin); true se achou a linha, false se não ou se deu erro.
     */
    public function definirAtivo($id, $ativo) {
        $valor = 0;
        if ($ativo) {
            $valor = 1;
        }
        $sql = "UPDATE usuario SET ativo = :ativo WHERE id = :id AND tipo = :tipo";
        $query = new Query();
        $linhas = $query->executeUpdate($sql, [":ativo" => $valor, ":id" => (int) $id, ":tipo" => ModelUsuario::TIPO_ADMIN]);
        return $linhas === 1;
    }

    /**
     * Grava só nome e telefone da conta ainda não excluída (UPDATE específico: não devolve dados antigos lidos no começo da
     * requisição). true se achou a linha, false se a conta foi excluída, não existe ou deu erro.
     */
    public function definirDados($id, $nome, $telefone) {
        $sql = "UPDATE usuario SET nome = :nome, telefone = :telefone WHERE id = :id AND excluido_em IS NULL";
        $query = new Query();
        $linhas = $query->executeUpdate($sql, [":nome" => $nome, ":telefone" => $telefone, ":id" => (int) $id]);
        return $linhas === 1;
    }

    /**
     * Grava só o nome da conta ainda não excluída; true se achou a linha, false se não ou se deu erro.
     */
    public function definirNome($id, $nome) {
        $sql = "UPDATE usuario SET nome = :nome WHERE id = :id AND excluido_em IS NULL";
        $query = new Query();
        $linhas = $query->executeUpdate($sql, [":nome" => $nome, ":id" => (int) $id]);
        return $linhas === 1;
    }

    /**
     * Grava só o hash da senha da conta ainda não excluída; true se achou a linha, false se não ou se deu erro.
     */
    public function definirSenha($id, $hash) {
        $sql = "UPDATE usuario SET senha = :senha WHERE id = :id AND excluido_em IS NULL";
        $query = new Query();
        $linhas = $query->executeUpdate($sql, [":senha" => $hash, ":id" => (int) $id]);
        return $linhas === 1;
    }

    /**
     * Usuários que têm registros na auditoria, por nome (para o filtro de autor do painel); [] se nenhum, null se deu erro.
     */
    public function getAutoresDaAuditoria() {
        $sql = "SELECT u.* FROM usuario u WHERE u.excluido_em IS NULL AND EXISTS (SELECT 1 FROM auditoria a WHERE a.id_usuario = u.id) ORDER BY u.nome, u.id";
        return $this->getModelsBySql($sql);
    }

    /**
     * Lê o usuário travando a linha (FOR UPDATE), dentro de transação; null se não existe ou deu erro (confira isErro).
     */
    public function bloquearPorId($id) {
        return $this->getModelBySql("SELECT * FROM usuario WHERE id = :id FOR UPDATE", [":id" => (int) $id]);
    }

    /**
     * Anonimiza a conta do cliente excluída pelo titular: nome, e-mail e senha trocados (o hash vem de um token aleatório, que ninguém
     * conhece), telefone, e-mail pedido e duas etapas zerados e excluido_em = agora. Só vale para conta ainda não excluída:
     * devolve true se anonimizou e false se não ou se deu erro.
     */
    public function anonimizar($id, $senhaHash) {
        $sql = "UPDATE usuario SET nome = :nome, email = :email, senha = :senha, telefone = NULL, email_novo = NULL,"
            . " totp_segredo = NULL, totp_ativo_em = NULL, totp_passo = NULL, excluido_em = NOW()"
            . " WHERE id = :id AND excluido_em IS NULL";
        $query = new Query();
        $linhas = $query->executeUpdate($sql, [
            ":nome" => ModelUsuario::NOME_EXCLUIDO,
            ":email" => ModelUsuario::getEmailExcluido($id),
            ":senha" => $senhaHash,
            ":id" => (int) $id
        ]);
        return $linhas === 1;
    }

    /**
     * Grava a confirmação do e-mail (agora, pelo relógio do banco); a primeira confirmação é mantida.
     */
    public function marcarVerificado($idUsuario) {
        $query = new Query();
        return $query->executeSql("UPDATE usuario SET verificado_em = COALESCE(verificado_em, NOW()) WHERE id = :id", [
            ":id" => (int) $idUsuario
        ]);
    }

    /**
     * Guarda o e-mail pedido na troca (só o dono da conta); o e-mail de login continua o antigo até o clique no link.
     */
    public function marcarEmailNovo($idUsuario, $emailNovo) {
        $query = new Query();
        return $query->executeSql("UPDATE usuario SET email_novo = :email_novo WHERE id = :id", [
            ":email_novo" => $emailNovo,
            ":id" => (int) $idUsuario
        ]);
    }

    /**
     * Efetiva a troca: o e-mail pedido vira o e-mail da conta, já confirmado (o clique no link o confirmou), e o pedido some.
     * Devolve TROCA_OK, TROCA_NENHUMA (sem pedido igual a $emailNovo), TROCA_DUPLICADO (outra conta já usa o e-mail) ou null em erro.
     */
    public function trocarEmail($idUsuario, $emailNovo) {
        $sql = "UPDATE usuario SET email = email_novo, verificado_em = NOW(), email_novo = NULL"
            . " WHERE id = :id AND email_novo = :email_novo";
        $query = new Query();
        $linhas = $query->executeUpdate($sql, [":id" => (int) $idUsuario, ":email_novo" => $emailNovo]);
        if ($linhas === null) {
            if ($query->isDuplicidade()) {
                return self::TROCA_DUPLICADO;
            }
            return null;
        }
        if ($linhas === 1) {
            return self::TROCA_OK;
        }
        return self::TROCA_NENHUMA;
    }

    /**
     * E56: clientes ativos com carrinho da conta parado (última alteração entre 24 h e 7 dias atrás), com item de produto publicado e
     * com estoque, inscrição da newsletter CONFIRMADA (o consentimento) e sem e-mail de carrinho (evento 8) nos últimos 7 dias nem
     * depois da última alteração do carrinho. Do mais parado ao menos, até $limite; com $idUsuario confere só esse cliente.
     * null se deu erro.
     */
    public function getComCarrinhoAbandonado($limite, $idUsuario = null) {
        $sql = "SELECT u.* FROM usuario u"
            . " INNER JOIN inscricao i ON i.email = u.email AND i.situacao = :confirmada"
            . " INNER JOIN (SELECT id_usuario, MAX(atualizado_em) AS ultima FROM carrinho WHERE id_usuario IS NOT NULL GROUP BY id_usuario) c"
            . " ON c.id_usuario = u.id"
            . " WHERE u.tipo = :cliente AND u.ativo = 1 AND u.excluido_em IS NULL"
            . " AND c.ultima < NOW() - INTERVAL 24 HOUR AND c.ultima > NOW() - INTERVAL 7 DAY"
            . " AND EXISTS (SELECT 1 FROM carrinho ci INNER JOIN variacao v ON v.id = ci.id_variacao"
            . " INNER JOIN produto p ON p.id = v.id_produto WHERE ci.id_usuario = u.id AND p.status = :publicado"
            . " AND v.quantidade - COALESCE((SELECT SUM(r.quantidade) FROM reserva r INNER JOIN pedido pr ON pr.id = r.id_pedido"
            . " WHERE r.id_variacao = v.id AND r.expira_em > NOW() AND pr.situacao = :aguardando), 0) >= 1)"
            . " AND NOT EXISTS (SELECT 1 FROM notificacao n WHERE n.evento = :evento AND n.email = u.email"
            . " AND (n.criado_em > NOW() - INTERVAL 7 DAY OR n.criado_em >= c.ultima))";
        $parametros = [
            ":confirmada" => ModelInscricao::SITUACAO_CONFIRMADA,
            ":cliente" => ModelUsuario::TIPO_CLIENTE,
            ":publicado" => ModelProduto::STATUS_PUBLICADO,
            ":aguardando" => ModelPedido::SITUACAO_AGUARDANDO,
            ":evento" => ModelNotificacao::EVENTO_CARRINHO
        ];
        if ($idUsuario !== null) {
            $sql .= " AND u.id = :id";
            $parametros[":id"] = (int) $idUsuario;
        }
        $sql .= " ORDER BY c.ultima, u.id LIMIT " . (int) $limite;
        return $this->getModelsBySql($sql, $parametros);
    }

}
