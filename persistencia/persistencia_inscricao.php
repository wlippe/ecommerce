<?php

namespace Persistencia;

use Model\ModelCampanha;
use Model\ModelGrupo;
use Model\ModelInscricao;
use Model\ModelToken;
use Model\ModelUsuario;
use Utils\Query;

/**
 * Persistência das inscrições da newsletter. A situação e o token mudam só por UPDATE condicional (renovar, confirmar), então
 * dois cliques ou duas requisições nunca confirmam nem enviam duas vezes.
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class PersistenciaInscricao extends PersistenciaPadrao {

    const ORDENS = [
        "email" => "i.email",
        "situacao" => "i.situacao",
        "origem" => "i.origem",
        "consentidoEm" => "i.consentido_em",
        "confirmadoEm" => "i.confirmado_em",
        "criadoEm" => "i.criado_em"
    ];

    private $duplicada = false;
    private $where = "";
    private $parametros = [];

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelInscricao::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "inscricao";
    }

    /** Mapeia as colunas da tabela para as propriedades do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("email")->notNull();
        $this->addColuna("id_usuario", "idUsuario")->foreignKey();
        $this->addColuna("origem")->notNull();
        $this->addColuna("situacao")->notNull();
        $this->addColuna("consentido_em", "consentidoEm")->notNull();
        $this->addColuna("ip")->notNull();
        $this->addColuna("seletor")->notNull();
        $this->addColuna("validador")->notNull();
        $this->addColuna("descadastro")->somenteLeitura();
        $this->addColuna("confirmado_em", "confirmadoEm")->somenteLeitura();
        $this->addColuna("descadastrado_em", "descadastradoEm")->somenteLeitura();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
        // Nome da conta do cliente: vem do JOIN das listas do painel; não existe na tabela.
        $this->addColuna("cliente")->somenteLeitura();
    }

    /**
     * A inscrição do e-mail (já normalizado), ou null se não existe (confira isErro).
     */
    public function getByEmail($email) {
        return $this->getModelBySql("SELECT * FROM inscricao WHERE email = :email", [":email" => $email]);
    }

    /**
     * Refaz o pedido de uma inscrição pendente ou descadastrada: volta a pendente com novo consentimento (data e IP), origem,
     * cliente e validador, mas só se o último e-mail de confirmação tem mais de 5 minutos (UPDATE condicional). 1 = renovou e
     * deve enviar o e-mail; 0 = confirmada ou pedido recente (nada a fazer); null se deu erro.
     */
    public function renovar($inscricao) {
        $query = new Query();
        return $query->executeUpdate("UPDATE inscricao SET situacao = :pendente, origem = :origem, id_usuario = :id_usuario,"
            . " consentido_em = NOW(), ip = :ip, validador = :validador, confirmado_em = NULL, descadastrado_em = NULL, atualizado_em = NOW()"
            . " WHERE id = :id AND situacao <> :confirmada AND atualizado_em < NOW() - INTERVAL :minutos MINUTE", [
            ":pendente" => ModelInscricao::SITUACAO_PENDENTE,
            ":origem" => (int) $inscricao->getOrigem(),
            ":id_usuario" => $inscricao->getIdUsuario(),
            ":ip" => $inscricao->getIp(),
            ":validador" => $inscricao->getValidador(),
            ":id" => (int) $inscricao->getId(),
            ":confirmada" => ModelInscricao::SITUACAO_CONFIRMADA,
            ":minutos" => ModelInscricao::MINUTOS_REENVIO
        ]);
    }

    /**
     * A inscrição pendente do token recebido, dentro dos 7 dias do último e-mail e com o validador certo; senão null (confira isErro).
     */
    public function getPendentePorToken($tokenPublico) {
        if (!ModelToken::isFormatoValido($tokenPublico)) {
            return null;
        }
        $inscricao = $this->getModelBySql("SELECT * FROM inscricao WHERE seletor = :seletor AND situacao = :pendente"
            . " AND atualizado_em >= NOW() - INTERVAL :dias DAY", [
            ":seletor" => ModelToken::extrairSeletor($tokenPublico),
            ":pendente" => ModelInscricao::SITUACAO_PENDENTE,
            ":dias" => ModelInscricao::DIAS_CONFIRMACAO
        ]);
        if ($inscricao === null || !$inscricao->isTokenPublicoValido($tokenPublico)) {
            return null;
        }
        return $inscricao;
    }

    /**
     * Confirma a inscrição pendente pelo validador lido e grava o novo (o token do e-mail de confirmação deixa de valer) e o token de descadastro.
     * 1 = confirmou; 0 = já mudou (outro clique ao mesmo tempo); null se deu erro.
     */
    public function confirmar($id, $validadorLido, $validadorNovo, $descadastro) {
        $query = new Query();
        return $query->executeUpdate("UPDATE inscricao SET situacao = :confirmada, confirmado_em = NOW(), validador = :novo, descadastro = :descadastro"
            . " WHERE id = :id AND situacao = :pendente AND validador = :lido", [
            ":confirmada" => ModelInscricao::SITUACAO_CONFIRMADA,
            ":novo" => $validadorNovo,
            ":descadastro" => $descadastro,
            ":id" => (int) $id,
            ":pendente" => ModelInscricao::SITUACAO_PENDENTE,
            ":lido" => $validadorLido
        ]);
    }

    /**
     * A inscrição do token de descadastro (qualquer situação), ou null se não existe (confira isErro).
     */
    public function getByDescadastro($token) {
        if (!ModelInscricao::isDescadastroValido($token)) {
            return null;
        }
        $inscricao = $this->getModelBySql("SELECT * FROM inscricao WHERE descadastro = :descadastro", [":descadastro" => $token]);
        if ($inscricao === null || !hash_equals((string) $inscricao->getDescadastro(), $token)) {
            return null;
        }
        return $inscricao;
    }

    /**
     * Descadastra a inscrição confirmada (UPDATE condicional). 1 = descadastrou; 0 = já não estava confirmada; null se deu erro.
     */
    public function descadastrar($id) {
        $query = new Query();
        return $query->executeUpdate("UPDATE inscricao SET situacao = :descadastrada, descadastrado_em = NOW()"
            . " WHERE id = :id AND situacao = :confirmada", [
            ":descadastrada" => ModelInscricao::SITUACAO_DESCADASTRADA,
            ":id" => (int) $id,
            ":confirmada" => ModelInscricao::SITUACAO_CONFIRMADA
        ]);
    }

    /**
     * Inscreve direto como confirmada o e-mail confirmado de um cliente (origem conta): consentimento agora, token e descadastro
     * já gravados no model. Devolve o id ou null (e-mail já inscrito = duplicada, ver isDuplicada).
     */
    public function inscreverConta($inscricao) {
        $query = new Query();
        $id = $query->executeInsert("INSERT INTO inscricao (email, id_usuario, origem, situacao, consentido_em, ip, seletor, validador,"
            . " descadastro, confirmado_em) VALUES (:email, :id_usuario, :origem, :situacao, NOW(), :ip, :seletor, :validador,"
            . " :descadastro, NOW())", [
            ":email" => $inscricao->getEmail(),
            ":id_usuario" => $inscricao->getIdUsuario(),
            ":origem" => ModelInscricao::ORIGEM_CONTA,
            ":situacao" => ModelInscricao::SITUACAO_CONFIRMADA,
            ":ip" => $inscricao->getIp(),
            ":seletor" => $inscricao->getSeletor(),
            ":validador" => $inscricao->getValidador(),
            ":descadastro" => $inscricao->getDescadastro()
        ]);
        $this->duplicada = $query->isDuplicidade();
        return $id;
    }

    /**
     * Indica se o último inscreverConta foi recusado porque o e-mail já tem inscrição (corrida de duas requisições).
     */
    public function isDuplicada() {
        return $this->duplicada;
    }

    /**
     * Confirma direto a inscrição pendente ou descadastrada de um cliente com e-mail confirmado, com novo consentimento, validador
     * e descadastro (UPDATE condicional). 1 = confirmou; 0 = já estava confirmada; null se deu erro.
     */
    public function confirmarConta($inscricao) {
        $query = new Query();
        return $query->executeUpdate("UPDATE inscricao SET situacao = :confirmada, origem = :origem, id_usuario = :id_usuario,"
            . " consentido_em = NOW(), ip = :ip, validador = :validador, descadastro = :descadastro, confirmado_em = NOW(),"
            . " descadastrado_em = NULL WHERE id = :id AND situacao <> :atual", [
            ":confirmada" => ModelInscricao::SITUACAO_CONFIRMADA,
            ":atual" => ModelInscricao::SITUACAO_CONFIRMADA,
            ":origem" => ModelInscricao::ORIGEM_CONTA,
            ":id_usuario" => $inscricao->getIdUsuario(),
            ":ip" => $inscricao->getIp(),
            ":validador" => $inscricao->getValidador(),
            ":descadastro" => $inscricao->getDescadastro(),
            ":id" => (int) $inscricao->getId()
        ]);
    }

    /**
     * Descadastra a inscrição pendente ou confirmada do e-mail (UPDATE condicional). Devolve as linhas mudadas ou null se deu erro.
     */
    public function descadastrarPorEmail($email) {
        $query = new Query();
        return $query->executeUpdate("UPDATE inscricao SET situacao = :descadastrada, descadastrado_em = NOW()"
            . " WHERE email = :email AND situacao <> :atual", [
            ":descadastrada" => ModelInscricao::SITUACAO_DESCADASTRADA,
            ":email" => $email,
            ":atual" => ModelInscricao::SITUACAO_DESCADASTRADA
        ]);
    }

    /**
     * Define o filtro das próximas listas do painel (getPagina, getFiltradas, contarFiltradas): situação (1 a 3, ou null) e a
     * busca no e-mail.
     */
    public function filtrar($situacao, $busca) {
        $this->where = "";
        $this->parametros = [];
        $condicoes = [];
        if ($situacao !== null) {
            $condicoes[] = "i.situacao = :situacao";
            $this->parametros[":situacao"] = (int) $situacao;
        }
        if ($busca !== null) {
            $condicoes[] = "i.email LIKE :busca";
            $this->parametros[":busca"] = $this->getTermoLike($busca);
        }
        if (!empty($condicoes)) {
            $this->where = " WHERE " . implode(" AND ", $condicoes);
        }
    }

    /**
     * Total do filtro atual, ou null se deu erro.
     */
    public function contarFiltradas() {
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total FROM inscricao i" . $this->where, $this->parametros);
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"];
    }

    /**
     * Uma página do painel (filtro e ordem de ORDENS, padrão da mais nova), com o nome da conta do cliente; preenche o total.
     * null se deu erro.
     */
    public function getPagina($pagina) {
        $pagina->setTotal(0);
        $total = $this->contarFiltradas();
        if ($total === null) {
            return null;
        }
        $pagina->setTotal($total);
        $sql = $this->getSqlListaPainel($pagina) . $this->getSqlLimite();
        return $this->getModelsBySql($sql, $this->parametros + $this->getParametrosLimite($pagina));
    }

    /**
     * Todas as inscrições do filtro atual, na ordem pedida e sem paginar (exportação). null se deu erro.
     */
    public function getFiltradas($pagina) {
        return $this->getModelsBySql($this->getSqlListaPainel($pagina), $this->parametros);
    }

    /** SQL da lista do painel, com o filtro atual e a ordem pedida. */
    private function getSqlListaPainel($pagina) {
        return "SELECT i.*, u.nome AS cliente FROM inscricao i LEFT JOIN usuario u ON u.id = i.id_usuario" . $this->where
            . $this->getSqlOrdem($pagina, self::ORDENS, "i.criado_em DESC, i.id DESC", "i.id DESC");
    }

    /**
     * Quantas inscrições há em cada situação (confirmadas, pendentes e descadastradas), numa consulta só. null se deu erro.
     */
    public function getResumo() {
        $query = new Query();
        $linhas = $query->fetchAll("SELECT situacao, COUNT(*) AS total FROM inscricao GROUP BY situacao");
        if ($linhas === null) {
            return null;
        }
        $totais = [];
        foreach ($linhas as $linha) {
            $totais[(int) $linha["situacao"]] = (int) $linha["total"];
        }
        $nomes = [
            ModelInscricao::SITUACAO_CONFIRMADA => "Confirmados",
            ModelInscricao::SITUACAO_PENDENTE => "Pendentes",
            ModelInscricao::SITUACAO_DESCADASTRADA => "Descadastrados"
        ];
        $grupos = [];
        foreach ($nomes as $situacao => $nome) {
            $quantidade = 0;
            if (isset($totais[$situacao])) {
                $quantidade = $totais[$situacao];
            }
            $grupo = new ModelGrupo();
            $grupo->setNome($nome)->setQuantidade($quantidade);
            $grupos[] = $grupo;
        }
        return $grupos;
    }

    /**
     * A inscrição com o nome da conta do cliente (linha do painel), ou null (confira isErro).
     */
    public function getPainelPorId($id) {
        return $this->getModelBySql("SELECT i.*, u.nome AS cliente FROM inscricao i LEFT JOIN usuario u ON u.id = i.id_usuario"
            . " WHERE i.id = :id", [":id" => (int) $id]);
    }

    /**
     * Trava a inscrição (FOR UPDATE) para o painel descadastrar; null se não existe (confira isErro).
     */
    public function bloquear($id) {
        return $this->getModelBySql("SELECT * FROM inscricao WHERE id = :id FOR UPDATE", [":id" => (int) $id]);
    }

    /**
     * Descadastra pelo painel a inscrição pendente ou confirmada (UPDATE condicional). 1 = descadastrou; 0 = já estava
     * descadastrada; null se deu erro.
     */
    public function descadastrarPorId($id) {
        $query = new Query();
        return $query->executeUpdate("UPDATE inscricao SET situacao = :descadastrada, descadastrado_em = NOW()"
            . " WHERE id = :id AND situacao <> :descadastrada_atual", [
            ":descadastrada" => ModelInscricao::SITUACAO_DESCADASTRADA,
            ":id" => (int) $id,
            ":descadastrada_atual" => ModelInscricao::SITUACAO_DESCADASTRADA
        ]);
    }

    /**
     * Condição e parâmetros de uma campanha (E56): só inscrição CONFIRMADA (consentimento) com link de descadastro e sem conta
     * desativada ou excluída com o e-mail; inativos e recorrentes exigem conta de cliente ativa e não excluída com o mesmo e-mail e a regra
     * de pedido pago (o critério do relatório). Com $idCampanha, tira quem já tem notificação dela.
     */
    private function getFiltroDestinatarios($segmento, $idCampanha, &$parametros) {
        $parametros = [":confirmada" => ModelInscricao::SITUACAO_CONFIRMADA];
        $sql = " FROM inscricao i WHERE i.situacao = :confirmada AND i.descadastro IS NOT NULL"
            . " AND NOT EXISTS (SELECT 1 FROM usuario d WHERE d.email = i.email AND (d.ativo = 0 OR d.excluido_em IS NOT NULL))";
        if ((int) $segmento === ModelCampanha::SEGMENTO_INATIVOS || (int) $segmento === ModelCampanha::SEGMENTO_RECORRENTES) {
            $parametros[":cliente"] = ModelUsuario::TIPO_CLIENTE;
            $persistenciaPedido = new PersistenciaPedido();
            $pagos = $persistenciaPedido->getSqlPagosSemPeriodo();
            $sql .= " AND EXISTS (SELECT 1 FROM usuario u WHERE u.email = i.email AND u.tipo = :cliente AND u.ativo = 1 AND u.excluido_em IS NULL"
                . " AND u.id IN (SELECT p.id_usuario FROM pedido p WHERE " . $pagos . " GROUP BY p.id_usuario HAVING ";
            if ((int) $segmento === ModelCampanha::SEGMENTO_INATIVOS) {
                $sql .= "MAX(p.pago_em) < NOW() - INTERVAL :dias DAY))";
                $parametros[":dias"] = ModelCampanha::DIAS_INATIVO;
            } else {
                $sql .= "COUNT(*) >= :pedidos))";
                $parametros[":pedidos"] = ModelCampanha::PEDIDOS_RECORRENTE;
            }
        }
        if ($idCampanha !== null) {
            $sql .= " AND NOT EXISTS (SELECT 1 FROM notificacao n WHERE n.id_campanha = :id_campanha AND n.email = i.email)";
            $parametros[":id_campanha"] = (int) $idCampanha;
        }
        return $sql;
    }

    /**
     * Quantos e-mails o segmento tem agora (E56, prévia da campanha). null se deu erro.
     */
    public function contarDestinatarios($segmento) {
        $parametros = [];
        $sql = $this->getFiltroDestinatarios($segmento, null, $parametros);
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total" . $sql, $parametros);
        if ($linha === null) {
            return null;
        }
        return (int) $linha["total"];
    }

    /**
     * Os próximos $limite destinatários do segmento que ainda não têm notificação da campanha (E56), relendo o consentimento
     * a cada chamada: quem se descadastrou deixa de aparecer. null se deu erro.
     */
    public function getDestinatarios($segmento, $idCampanha, $limite) {
        $parametros = [];
        $sql = $this->getFiltroDestinatarios($segmento, $idCampanha, $parametros);
        return $this->getModelsBySql("SELECT i.*" . $sql . " ORDER BY i.id LIMIT " . (int) $limite, $parametros);
    }

    /**
     * Apaga a inscrição do e-mail e as ligadas ao cliente, mesmo de um e-mail antigo (exclusão da conta, LGPD). true se não deu erro.
     */
    public function removerPorUsuario($id, $email) {
        $query = new Query();
        return $query->executeSql("DELETE FROM inscricao WHERE email = :email OR id_usuario = :id", [":email" => $email, ":id" => (int) $id]);
    }

    /**
     * Todas as inscrições do titular (a do e-mail atual e as ligadas ao cliente), da mais antiga à mais nova, para a exportação
     * (LGPD). null se deu erro.
     */
    public function getDoTitular($id, $email) {
        return $this->getModelsBySql("SELECT * FROM inscricao WHERE email = :email OR id_usuario = :id ORDER BY id", [":email" => $email, ":id" => (int) $id]);
    }

}
