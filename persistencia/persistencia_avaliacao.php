<?php

namespace Persistencia;

use Model\ModelAvaliacao;
use Model\ModelFuncionalidade;
use Model\ModelPedido;
use Utils\Query;

/**
 * Persistência das avaliações dos produtos (E54). A situação, a resposta e o conteúdo mudam só pelos UPDATE condicionais abaixo
 * (a situação lida precisa continuar a mesma): duas requisições juntas não se sobrepõem. Nada é apagado.
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class PersistenciaAvaliacao extends PersistenciaPadrao {

    // Ordenações da lista do painel: nome público (query "ordem") => coluna. Só estas valem.
    const ORDENS = [
        "criadoEm" => "a.criado_em",
        "produto" => "i.produto",
        "cliente" => "u.nome",
        "nota" => "a.nota",
        "situacao" => "a.situacao"
    ];

    // Colunas lidas com o JOIN (item e usuário), iguais nas consultas de lista e de detalhe.
    const SQL_COLUNAS = "a.*, i.produto AS produto, i.cor AS cor, i.tamanho AS tamanho, i.id_pedido AS id_pedido, u.nome AS nome, u.email AS email, u.excluido_em AS excluido";
    const SQL_DE = " FROM avaliacao a INNER JOIN item i ON i.id = a.id_item INNER JOIN usuario u ON u.id = a.id_usuario";

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelAvaliacao::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "avaliacao";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("id_item", "idItem")->notNull()->foreignKey();
        $this->addColuna("id_produto", "idProduto")->notNull()->foreignKey();
        $this->addColuna("id_usuario", "idUsuario")->notNull()->foreignKey();
        $this->addColuna("nota")->notNull();
        $this->addColuna("comentario");
        $this->addColuna("situacao")->notNull();
        $this->addColuna("motivo");
        $this->addColuna("resposta");
        $this->addColuna("respondido_em", "respondidoEm")->somenteLeitura();
        $this->addColuna("moderado_em", "moderadoEm")->somenteLeitura();
        $this->addColuna("criado_em", "criadoEm")->somenteLeitura();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
        // Lidas só pelo JOIN das consultas (item e usuário).
        $this->addColuna("produto")->somenteLeitura();
        $this->addColuna("cor")->somenteLeitura();
        $this->addColuna("tamanho")->somenteLeitura();
        $this->addColuna("id_pedido", "idPedido")->somenteLeitura();
        $this->addColuna("nome")->somenteLeitura();
        $this->addColuna("email")->somenteLeitura();
        $this->addColuna("excluido")->somenteLeitura();
    }

    /**
     * A avaliação do item (uma por item), ou null se não há (confira isErro() para distinguir de erro).
     */
    public function getByItem($idItem) {
        return $this->getModelByColumnValue("id_item", (int) $idItem);
    }

    /**
     * Uma avaliação com os dados do JOIN (produto, cliente, pedido) e as fotos, para o painel; null se não existe ou deu erro.
     */
    public function getDetalhe($id) {
        $avaliacoes = $this->getModelsBySql("SELECT " . self::SQL_COLUNAS . self::SQL_DE . " WHERE a.id = :id", [":id" => (int) $id]);
        if ($avaliacoes === null || empty($avaliacoes)) {
            return null;
        }
        if ($this->carregarFotos($avaliacoes) === null) {
            return null;
        }
        return $avaliacoes[0];
    }

    /**
     * Uma página da moderação do painel, com as fotos: situacao (1 a 3, ou null = todas), busca por produto, nome ou e-mail do
     * cliente e a ordem da Pagina (padrão: mais antiga primeiro, para a fila andar). Preenche o total; null se deu erro.
     */
    public function getPagina($pagina, $situacao) {
        $pagina->setTotal(0);
        $condicoes = [];
        $parametros = [];
        if ($situacao !== null) {
            $condicoes[] = "a.situacao = :situacao";
            $parametros[":situacao"] = (int) $situacao;
        }
        if ($pagina->getBusca() !== null) {
            $condicoes[] = "(i.produto LIKE :busca1 OR u.nome LIKE :busca2 OR u.email LIKE :busca3)";
            $termo = $this->getTermoLike($pagina->getBusca());
            $parametros[":busca1"] = $termo;
            $parametros[":busca2"] = $termo;
            $parametros[":busca3"] = $termo;
        }
        $where = "";
        if (!empty($condicoes)) {
            $where = " WHERE " . implode(" AND ", $condicoes);
        }

        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total" . self::SQL_DE . $where, $parametros);
        if ($linha === null) {
            return null;
        }
        $pagina->setTotal($linha["total"]);

        $sql = "SELECT " . self::SQL_COLUNAS . self::SQL_DE . $where
            . $this->getSqlOrdem($pagina, self::ORDENS, "a.criado_em, a.id", "a.id")
            . $this->getSqlLimite();
        $avaliacoes = $this->getModelsBySql($sql, $parametros + $this->getParametrosLimite($pagina));
        return $this->carregarFotos($avaliacoes);
    }

    /**
     * Uma página das avaliações aprovadas do produto, da mais recente para a mais antiga, com as fotos e na visão pública.
     * Preenche o total da Pagina; null se deu erro.
     */
    public function getPublicas($idProduto, $pagina) {
        $pagina->setTotal(0);
        $parametros = [":id_produto" => (int) $idProduto, ":situacao" => ModelAvaliacao::SITUACAO_APROVADA];
        $where = " WHERE a.id_produto = :id_produto AND a.situacao = :situacao";
        $query = new Query();
        $linha = $query->fetch("SELECT COUNT(*) AS total" . self::SQL_DE . $where, $parametros);
        if ($linha === null) {
            return null;
        }
        $pagina->setTotal($linha["total"]);

        $sql = "SELECT " . self::SQL_COLUNAS . self::SQL_DE . $where . " ORDER BY a.criado_em DESC, a.id DESC" . $this->getSqlLimite();
        $avaliacoes = $this->getModelsBySql($sql, $parametros + $this->getParametrosLimite($pagina));
        $avaliacoes = $this->carregarFotos($avaliacoes);
        if ($avaliacoes === null) {
            return null;
        }
        foreach ($avaliacoes as $avaliacao) {
            $avaliacao->setVisao(ModelAvaliacao::VISAO_PUBLICA);
        }
        return $avaliacoes;
    }

    /**
     * As avaliações aprovadas mais recentes do produto (até o limite), sem fotos, para o JSON-LD; null se deu erro.
     */
    public function getRecentesPublicas($idProduto, $limite) {
        $sql = "SELECT " . self::SQL_COLUNAS . self::SQL_DE
            . " WHERE a.id_produto = :id_produto AND a.situacao = :situacao ORDER BY a.criado_em DESC, a.id DESC LIMIT :limite";
        return $this->getModelsBySql($sql, [":id_produto" => (int) $idProduto, ":situacao" => ModelAvaliacao::SITUACAO_APROVADA, ":limite" => (int) $limite]);
    }

    /**
     * Média (uma casa) e total das avaliações aprovadas de cada produto, numa consulta agregada, gravados nos produtos recebidos
     * (sem aprovada, total 0 e média null). Devolve a lista ou null se deu erro.
     */
    public function carregarResumo($produtos) {
        if ($produtos === null) {
            return null;
        }
        // F03: com a funcionalidade "avaliacoes" desligada o resumo não é carregado (JSON, bloco e JSON-LD o omitem).
        $funcionalidade = new PersistenciaFuncionalidade();
        if (!$funcionalidade->isAtiva(ModelFuncionalidade::CHAVE_AVALIACOES)) {
            return $produtos;
        }
        if (empty($produtos)) {
            return $produtos;
        }
        $ids = [];
        foreach ($produtos as $produto) {
            $ids[] = (int) $produto->getId();
        }
        $parametros = $this->getParametrosIds($ids);
        $parametros[":situacao"] = ModelAvaliacao::SITUACAO_APROVADA;
        $query = new Query();
        $linhas = $query->fetchAll("SELECT id_produto, ROUND(AVG(nota), 1) AS media, COUNT(*) AS total FROM avaliacao WHERE situacao = :situacao AND id_produto IN ("
            . implode(", ", array_diff(array_keys($parametros), [":situacao"])) . ") GROUP BY id_produto", $parametros);
        if ($linhas === null) {
            return null;
        }
        $resumos = [];
        foreach ($linhas as $linha) {
            $resumos[(int) $linha["id_produto"]] = $linha;
        }
        foreach ($produtos as $produto) {
            $produto->setAvaliacaoTotal(0)->setAvaliacaoMedia(null);
            if (isset($resumos[(int) $produto->getId()])) {
                $produto->setAvaliacaoTotal((int) $resumos[(int) $produto->getId()]["total"]);
                $produto->setAvaliacaoMedia((float) $resumos[(int) $produto->getId()]["media"]);
            }
        }
        return $produtos;
    }

    /**
     * Preenche as fotos de cada avaliação com uma consulta só. Devolve a lista ou null se veio null ou deu erro.
     */
    public function carregarFotos($avaliacoes) {
        if ($avaliacoes === null) {
            return null;
        }
        $ids = [];
        foreach ($avaliacoes as $avaliacao) {
            $ids[] = (int) $avaliacao->getId();
        }
        $persistenciaFoto = new PersistenciaFoto();
        $fotos = $persistenciaFoto->getAgrupadasPorAvaliacao($ids);
        if ($fotos === null) {
            return null;
        }
        foreach ($avaliacoes as $avaliacao) {
            $avaliacao->setFotos([]);
            if (isset($fotos[(int) $avaliacao->getId()])) {
                $avaliacao->setFotos($fotos[(int) $avaliacao->getId()]);
            }
        }
        return $avaliacoes;
    }

    /**
     * Liga a avaliação (com as fotos) a cada item dos pedidos (que já têm os itens) e marca os que podem ser avaliados: pedido
     * concluído e entregue e item com produto. Uma consulta só; devolve a lista ou null se deu erro.
     */
    public function carregarNosItens($pedidos) {
        if ($pedidos === null) {
            return null;
        }
        // F03: desligada, nenhum item vem com avaliação nem fica avaliável (some o botão "Avaliar").
        $funcionalidade = new PersistenciaFuncionalidade();
        if (!$funcionalidade->isAtiva(ModelFuncionalidade::CHAVE_AVALIACOES)) {
            return $pedidos;
        }
        $idsItens = [];
        foreach ($pedidos as $pedido) {
            foreach ($pedido->getItens() as $item) {
                $idsItens[] = (int) $item->getId();
            }
        }
        $mapa = [];
        if (!empty($idsItens)) {
            $parametros = $this->getParametrosIds($idsItens);
            $avaliacoes = $this->getModelsBySql("SELECT a.* FROM avaliacao a WHERE a.id_item IN (" . implode(", ", array_keys($parametros)) . ")", $parametros);
            if ($this->carregarFotos($avaliacoes) === null) {
                return null;
            }
            foreach ($avaliacoes as $avaliacao) {
                $mapa[(int) $avaliacao->getIdItem()] = $avaliacao;
            }
        }
        foreach ($pedidos as $pedido) {
            $entregue = (int) $pedido->getSituacao() === ModelPedido::SITUACAO_CONCLUIDO && (int) $pedido->getEnvioSituacao() === ModelPedido::ENVIO_ENTREGUE;
            foreach ($pedido->getItens() as $item) {
                $item->setAvaliavel($entregue && $item->getIdProduto() !== null);
                $item->setAvaliacao(null);
                if (isset($mapa[(int) $item->getId()])) {
                    $item->setAvaliacao($mapa[(int) $item->getId()]);
                }
            }
        }
        return $pedidos;
    }

    /**
     * Avaliações do cliente com o produto, para o "Baixar meus dados" (LGPD), da mais antiga para a mais nova; null se deu erro.
     */
    public function getByUsuario($idUsuario) {
        return $this->getModelsBySql("SELECT " . self::SQL_COLUNAS . self::SQL_DE . " WHERE a.id_usuario = :id_usuario ORDER BY a.criado_em, a.id", [":id_usuario" => (int) $idUsuario]);
    }

    /**
     * Moderação: leva a avaliação da situação lida para a nova (recusada grava o motivo) com UPDATE condicional pela situação
     * e pelo atualizado_em que o painel viu: 1 mudou, 0 outra requisição mudou antes, null erro.
     */
    public function moderar($lida, $situacao, $motivo, $atualizadoEm) {
        $query = new Query();
        return $query->executeUpdate("UPDATE avaliacao SET situacao = :nova, motivo = :motivo, moderado_em = NOW() WHERE id = :id AND situacao = :lida AND atualizado_em = :visto",
            [":nova" => (int) $situacao, ":motivo" => $motivo, ":id" => (int) $lida->getId(), ":lida" => (int) $lida->getSituacao(), ":visto" => $atualizadoEm]);
    }

    /**
     * Resposta pública da loja (vazia apaga), só de avaliação aprovada: 1 gravou, 0 a situação mudou, null erro.
     */
    public function responder($id, $resposta) {
        $sql = "UPDATE avaliacao SET resposta = :resposta, respondido_em = NULL WHERE id = :id AND situacao = :situacao";
        if ($resposta !== null) {
            $sql = "UPDATE avaliacao SET resposta = :resposta, respondido_em = NOW() WHERE id = :id AND situacao = :situacao";
        }
        $query = new Query();
        return $query->executeUpdate($sql, [":resposta" => $resposta, ":id" => (int) $id, ":situacao" => ModelAvaliacao::SITUACAO_APROVADA]);
    }

    /**
     * O autor corrige a própria avaliação (nota e comentário) enquanto ela não foi publicada: volta para a análise e limpa o
     * motivo e a hora da moderação. UPDATE condicional pela situação lida (pendente ou recusada): 1 gravou, 0 mudou, null erro.
     */
    public function editar($lida, $nota, $comentario) {
        $query = new Query();
        return $query->executeUpdate("UPDATE avaliacao SET nota = :nota, comentario = :comentario, situacao = :pendente, motivo = NULL, moderado_em = NULL, atualizado_em = NOW()"
            . " WHERE id = :id AND situacao = :lida AND situacao <> :aprovada",
            [":nota" => (int) $nota, ":comentario" => $comentario, ":pendente" => ModelAvaliacao::SITUACAO_PENDENTE, ":id" => (int) $lida->getId(),
                ":lida" => (int) $lida->getSituacao(), ":aprovada" => ModelAvaliacao::SITUACAO_APROVADA]);
    }

    /**
     * Marca a avaliação como alterada agora (a troca de fotos também conta para a moderação): 1 marcou, null erro.
     */
    public function tocar($id) {
        $query = new Query();
        return $query->executeUpdate("UPDATE avaliacao SET atualizado_em = NOW() WHERE id = :id", [":id" => (int) $id]);
    }

}
