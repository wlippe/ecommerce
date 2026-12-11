<?php

namespace Persistencia;

use Model\ModelFuncionalidade;
use Utils\Log;
use Utils\Query;

/**
 * Persistência do liga/desliga das funcionalidades (F03). O mapa chave => ligada é lido uma vez por requisição (cache estático) e
 * serve ao roteador, às views e à API; chave sem linha vale como ligada. Erro no banco ao ler o mapa vai para o Log e tudo vale
 * como ligado (o núcleo segue respondendo; uma falha do banco não vira 500 em toda tela).
 * @author Walter Felipe Bachmann
 * @since 02/12/2026
 */
class PersistenciaFuncionalidade extends PersistenciaPadrao {

    private static $mapa = null;

    /** Classe do model que esta persistência monta. */
    public function getModelClass() {
        return ModelFuncionalidade::class;
    }

    /** Nome da tabela no banco. */
    public function getTable() {
        return "funcionalidade";
    }

    /** Liga cada coluna da tabela à propriedade do model. */
    public function setRelacionamento() {
        $this->addColuna("id")->primaryKey()->autoIncrement();
        $this->addColuna("chave")->notNull();
        $this->addColuna("ativo")->notNull();
        $this->addColuna("atualizado_em", "atualizadoEm")->somenteLeitura();
    }

    /**
     * Mapa chave => ligada (bool) das linhas gravadas, lido uma vez por requisição; [] (tudo ligado) se deu erro.
     */
    public function getMapa() {
        if (self::$mapa === null) {
            $funcionalidades = $this->getModelsBySql("SELECT * FROM funcionalidade");
            if ($funcionalidades === null) {
                Log::erro("Funcionalidades: erro ao ler o liga/desliga; todas valem como ligadas nesta requisição.");
                $funcionalidades = [];
            }
            self::$mapa = self::montarMapa($funcionalidades);
        }
        return self::$mapa;
    }

    /**
     * Diz se a funcionalidade vale nesta requisição (ligada e com as dependências ligadas).
     */
    public function isAtiva($chave) {
        return ModelFuncionalidade::isEfetivaNoMapa($chave, $this->getMapa());
    }

    /**
     * Diz se o meio de pagamento do tipo (recebimento.tipo) pode ser usado agora: a funcionalidade dele efetiva (tipo sem
     * funcionalidade, como um tipo futuro, não é recusado aqui).
     */
    public function isPagamentoAtivo($tipo) {
        $chave = ModelFuncionalidade::getChavePagamento($tipo);
        return $chave === null || $this->isAtiva($chave);
    }

    /**
     * Igual ao isPagamentoAtivo, para a forma de entrega do tipo (transportadora.tipo).
     */
    public function isEntregaAtiva($tipo) {
        $chave = ModelFuncionalidade::getChaveEntrega($tipo);
        return $chave === null || $this->isAtiva($chave);
    }

    /**
     * Chaves efetivas nesta requisição, na ordem da lista (a meta "loja" e o usuário atual do painel).
     */
    public function getChavesAtivas() {
        return ModelFuncionalidade::getEfetivas($this->getMapa());
    }

    /**
     * Trava todas as linhas como em bloquearTodas e devolve o mapa chave => ligada (sem o cache); null se deu erro. Para quem
     * confere a proteção de venda no cadastro de pagamentos e de transportadoras.
     */
    public function bloquearMapa() {
        $linhas = $this->getModelsBySql("SELECT * FROM funcionalidade ORDER BY id FOR UPDATE");
        if ($linhas === null) {
            return null;
        }
        return self::montarMapa($linhas);
    }

    /**
     * Todas as funcionalidades da lista fixa, na ordem da tela, com a linha do banco (sem linha = ligada) e a efetiva; lê o banco
     * de novo (sem o cache) e devolve null se deu erro.
     */
    public function getTodas() {
        $linhas = $this->getModelsBySql("SELECT * FROM funcionalidade");
        if ($linhas === null) {
            return null;
        }
        return self::completar($linhas);
    }

    /**
     * Trava todas as linhas (FOR UPDATE, id crescente) e devolve a lista completa como em getTodas; null se deu erro. Travar todas
     * deixa duas mudanças juntas em série, para a regra do último meio de pagamento e da última entrega valer.
     */
    public function bloquearTodas() {
        $linhas = $this->getModelsBySql("SELECT * FROM funcionalidade ORDER BY id FOR UPDATE");
        if ($linhas === null) {
            return null;
        }
        return self::completar($linhas);
    }

    /**
     * Grava o liga/desliga da chave (UPDATE; sem linha, insere) e devolve o id da linha, ou null se deu erro. Limpa o cache.
     */
    public function gravar($chave, $ativo) {
        self::$mapa = null;
        $parametros = [":chave" => $chave, ":ativo" => (int) $ativo];
        $query = new Query();
        $linhas = $query->executeUpdate("UPDATE funcionalidade SET ativo = :ativo WHERE chave = :chave", $parametros);
        if ($linhas === null) {
            return null;
        }
        if ($linhas > 0) {
            $linha = $query->fetch("SELECT id FROM funcionalidade WHERE chave = :chave", [":chave" => $chave]);
            if ($linha === null) {
                return null;
            }
            return (int) $linha["id"];
        }
        $funcionalidade = new ModelFuncionalidade();
        $funcionalidade->setChave($chave);
        $funcionalidade->setAtivo((int) $ativo);
        if ($this->insere($funcionalidade) === null) {
            return null;
        }
        return (int) $funcionalidade->getId();
    }

    /** Monta o mapa de funcionalidades por chave. */
    private static function montarMapa($funcionalidades) {
        $mapa = [];
        foreach ($funcionalidades as $funcionalidade) {
            $mapa[$funcionalidade->getChave()] = $funcionalidade->isAtivo();
        }
        return $mapa;
    }

    /**
     * Monta a lista fixa a partir das linhas lidas (linha de chave desconhecida é ignorada; chave sem linha entra ligada) e
     * preenche a efetiva.
     */
    private static function completar($linhas) {
        $porChave = [];
        foreach ($linhas as $linha) {
            $porChave[$linha->getChave()] = $linha;
        }
        $mapa = self::montarMapa($linhas);
        $funcionalidades = [];
        foreach (array_keys(ModelFuncionalidade::NOMES) as $chave) {
            $funcionalidade = new ModelFuncionalidade();
            $funcionalidade->setChave($chave);
            if (isset($porChave[$chave])) {
                $funcionalidade = $porChave[$chave];
            }
            $funcionalidade->setEfetiva(ModelFuncionalidade::isEfetivaNoMapa($chave, $mapa));
            $funcionalidades[] = $funcionalidade;
        }
        return $funcionalidades;
    }

}
