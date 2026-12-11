<?php

namespace Controller;

use Model\ModelDestaque;
use Model\ModelSecao;
use Persistencia\PersistenciaDestaque;
use Persistencia\PersistenciaProduto;
use Persistencia\PersistenciaSecao;
use Utils\Sanitizacao;
use Utils\Validate;

/**
 * API das seções da home da loja: leitura pública (as ativas já com os produtos de cada uma) e, no painel, lista, cadastro/edição,
 * exclusão e troca de posição. Na seção manual, os produtos escolhidos são uma lista filha sincronizada na edição.
 * @author Walter Felipe Bachmann
 * @since 29/11/2026
 */
class ControllerSecao extends ControllerPadrao {

    const MENSAGEM_NAO_ENCONTRADA = "Seção não encontrada.";
    const DIRECAO_SUBIR = "subir";
    const DIRECAO_DESCER = "descer";

    /**
     * GET público: as seções ativas na ordem da loja, cada uma com os produtos publicados e com disponível (formato do catálogo,
     * até o limite). Seção sem nenhum produto não sai.
     */
    public function listar() {
        $persistencia = new PersistenciaSecao();
        $secoes = $persistencia->getAtivas();
        if ($secoes === null) {
            $this->responderErroInterno();
            return;
        }
        $persistenciaProduto = new PersistenciaProduto();
        $resposta = [];
        foreach ($secoes as $secao) {
            $candidatos = $this->getCandidatos($persistenciaProduto, $secao);
            $candidatos = $persistenciaProduto->carregarRelacionamentos($candidatos);
            if ($candidatos === null) {
                $this->responderErroInterno();
                return;
            }
            $produtos = [];
            foreach ($candidatos as $produto) {
                if ($produto->getDisponivelTotal() > 0 && count($produtos) < (int) $secao->getLimite()) {
                    $produtos[] = $produto;
                }
            }
            if (count($produtos) > 0) {
                $secao->setProdutos($produtos);
                $resposta[] = $secao;
            }
        }
        $this->responderSucesso($resposta);
    }

    /**
     * Painel, GET: todas as seções (ativas ou não) na ordem da loja, com os ids dos produtos destacados.
     */
    public function todas() {
        $persistencia = new PersistenciaSecao();
        $secoes = $persistencia->getTodas();
        if ($secoes === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSucesso($secoes);
    }

    /**
     * POST: sem id cadastra no fim da lista; com id altera a própria seção (404 se não existe). No tipo manual, produtos[] (ids em ordem) é sincronizado:
     * o destaque que continua mantém o id (só a ordem é acertada), só o novo é inserido e só o retirado é apagado.
     */
    public function salvar() {
        $id = $this->getInteiro("id");
        $persistencia = new PersistenciaSecao();
        $model = new ModelSecao();
        if ($id !== null) {
            $model = $persistencia->getById($id);
            if ($model === null && $persistencia->isErro()) {
                $this->responderErroInterno();
                return;
            }
            if ($model === null) {
                $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
                return;
            }
        }

        $titulo = $this->getTexto("titulo");
        $tipo = $this->getInteiro("tipo");
        $limite = $this->getInteiro("limite");
        $ativo = $this->getBooleano("ativo");

        $validate = new Validate();
        $validate->required("titulo", $titulo)->max("titulo", $titulo, ModelSecao::TAMANHO_TITULO);
        if (!ModelSecao::isTipoValido($tipo)) {
            $validate->addError("tipo", "Escolha o tipo da seção.");
        }
        if ($limite === null || $limite < ModelSecao::LIMITE_MINIMO || $limite > ModelSecao::LIMITE_MAXIMO) {
            $validate->addError("limite", "Informe de " . ModelSecao::LIMITE_MINIMO . " a " . ModelSecao::LIMITE_MAXIMO . " produtos.");
        }

        $idsProdutos = [];
        if ($tipo === ModelSecao::TIPO_MANUAL) {
            $idsProdutos = $this->lerProdutos($validate);
        }
        if ($id === null) {
            $total = $persistencia->contar();
            if ($total === null) {
                $this->responderErroInterno();
                return;
            }
            if ($total >= ModelSecao::MAXIMO_SECOES) {
                $validate->addError("titulo", "Limite de " . ModelSecao::MAXIMO_SECOES . " seções atingido.");
            }
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $model->setTitulo($titulo);
        $model->setTipo($tipo);
        $model->setLimite($limite);
        if ($ativo !== null) {
            $model->setAtivo((int) $ativo);
        }
        if ($id === null) {
            $proxima = $persistencia->getProximaOrdem();
            if ($proxima === null) {
                $this->responderErroInterno();
                return;
            }
            $model->setOrdem($proxima);
        }

        $persistenciaDestaque = new PersistenciaDestaque();
        $gravou = $this->emTransacao(function () use ($persistencia, $persistenciaDestaque, $model, $id, $tipo, $idsProdutos) {
            if ($id === null) {
                if ($persistencia->insere($model) === null) {
                    return false;
                }
            } else if (!$persistencia->altera($model)) {
                return false;
            }
            // Fora do tipo manual os destaques ficam como estão: voltar ao manual reaproveita a escolha.
            if ($tipo === ModelSecao::TIPO_MANUAL) {
                return $this->sincronizarDestaques($persistenciaDestaque, $model->getId(), $idsProdutos);
            }
            return true;
        });
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }

        $salva = $this->getComDestaques($persistencia, $model->getId());
        if ($salva === null) {
            $this->responderErroInterno();
            return;
        }
        if ($id === null) {
            $this->responderCriado($salva);
            return;
        }
        $this->responderSucesso($salva);
    }

    /**
     * POST (id): exclui a seção; os destaques saem em cascata. 204; inexistente responde 404.
     */
    public function remover() {
        $id = $this->getInteiro("id");
        if ($id === null) {
            $validate = new Validate();
            $validate->addError("id", "Informe a seção a excluir.");
            $this->responderErroValidacao($validate);
            return;
        }
        $persistencia = new PersistenciaSecao();
        $model = $persistencia->getById($id);
        if ($model === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($model === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        if (!$persistencia->delete($model)) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSemConteudo();
    }

    /**
     * POST (id, direcao: subir ou descer): troca a posição da seção com a vizinha, numa transação com a lista travada. Na ponta da
     * lista não há o que trocar e responde 204 do mesmo jeito.
     */
    public function ordem() {
        $id = $this->getInteiro("id");
        $direcao = $this->getTexto("direcao");
        $validate = new Validate();
        $validate->required("id", $id);
        if ($direcao !== self::DIRECAO_SUBIR && $direcao !== self::DIRECAO_DESCER) {
            $validate->addError("direcao", "Informe subir ou descer.");
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $persistencia = new PersistenciaSecao();
        $achou = false;
        $gravou = $this->emTransacao(function () use ($persistencia, $id, $direcao, &$achou) {
            $secoes = $persistencia->bloquearTodas();
            if ($secoes === null) {
                return false;
            }
            $posicao = null;
            foreach ($secoes as $indice => $secao) {
                if ((int) $secao->getId() === $id) {
                    $posicao = $indice;
                }
            }
            if ($posicao === null) {
                return true;
            }
            $achou = true;
            $vizinha = $posicao + 1;
            if ($direcao === self::DIRECAO_SUBIR) {
                $vizinha = $posicao - 1;
            }
            if (!isset($secoes[$vizinha])) {
                return true;
            }
            // Troca as posições na lista e regrava a ordem 1..n só do que mudou (ordens iguais não travam a troca).
            $troca = $secoes[$posicao];
            $secoes[$posicao] = $secoes[$vizinha];
            $secoes[$vizinha] = $troca;
            foreach ($secoes as $indice => $secao) {
                if ((int) $secao->getOrdem() !== $indice + 1 && !$persistencia->gravarOrdem($secao->getId(), $indice + 1)) {
                    return false;
                }
            }
            return true;
        });
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        if (!$achou) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        $this->responderSemConteudo();
    }

    /**
     * Candidatos da seção pelo tipo, já limitados a CANDIDATOS (o filtro do disponível e o limite vêm depois); null se deu erro.
     */
    private function getCandidatos($persistenciaProduto, $secao) {
        $tipo = (int) $secao->getTipo();
        if ($tipo === ModelSecao::TIPO_OFERTAS) {
            return $persistenciaProduto->getEmOferta(ModelSecao::CANDIDATOS);
        }
        if ($tipo === ModelSecao::TIPO_MAIS_VENDIDOS) {
            return $persistenciaProduto->getMaisVendidos(ModelSecao::CANDIDATOS, ModelSecao::DIAS_MAIS_VENDIDOS);
        }
        if ($tipo === ModelSecao::TIPO_MANUAL) {
            return $persistenciaProduto->getDestacados($secao->getId(), ModelSecao::CANDIDATOS);
        }
        return $persistenciaProduto->getNovidades(ModelSecao::CANDIDATOS);
    }

    /**
     * Lê produtos[] (ids em ordem, sem repetir) e valida: pelo menos 1, até MAXIMO_DESTAQUES, todos existentes. Erros vão no Validate (campo "produtos").
     */
    private function lerProdutos($validate) {
        $ids = [];
        foreach ($this->getListaTexto("produtos") as $texto) {
            $idProduto = Sanitizacao::inteiro($texto);
            if ($idProduto === null || $idProduto < 1) {
                $validate->addError("produtos", "Produto inválido na lista.");
                return [];
            }
            if (!in_array($idProduto, $ids, true)) {
                $ids[] = $idProduto;
            }
        }
        if (count($ids) === 0) {
            $validate->addError("produtos", "Escolha pelo menos um produto.");
            return [];
        }
        if (count($ids) > ModelSecao::MAXIMO_DESTAQUES) {
            $validate->addError("produtos", "Escolha no máximo " . ModelSecao::MAXIMO_DESTAQUES . " produtos.");
            return [];
        }
        $persistenciaProduto = new PersistenciaProduto();
        foreach ($ids as $idProduto) {
            if ($persistenciaProduto->getById($idProduto) === null) {
                $validate->addError("produtos", "Produto não encontrado na lista.");
                return [];
            }
        }
        return $ids;
    }

    /**
     * Sincroniza a lista filha dentro da transação: o destaque que continua mantém o id (só a ordem é acertada, se mudou), o produto novo
     * é inserido e o retirado é apagado. A ordem final é a posição na lista (1..n).
     */
    private function sincronizarDestaques($persistenciaDestaque, $idSecao, $idsProdutos) {
        $atuais = $persistenciaDestaque->getBySecao($idSecao);
        if ($atuais === null) {
            return false;
        }
        $porProduto = [];
        foreach ($atuais as $destaque) {
            $porProduto[(int) $destaque->getIdProduto()] = $destaque;
        }
        foreach ($idsProdutos as $indice => $idProduto) {
            $ordem = $indice + 1;
            if (isset($porProduto[$idProduto])) {
                $destaque = $porProduto[$idProduto];
                if ((int) $destaque->getOrdem() !== $ordem) {
                    $destaque->setOrdem($ordem);
                    if (!$persistenciaDestaque->altera($destaque)) {
                        return false;
                    }
                }
                unset($porProduto[$idProduto]);
                continue;
            }
            $destaque = new ModelDestaque();
            $destaque->setIdSecao($idSecao);
            $destaque->setIdProduto($idProduto);
            $destaque->setOrdem($ordem);
            if ($persistenciaDestaque->insere($destaque) === null) {
                return false;
            }
        }
        foreach ($porProduto as $retirado) {
            if (!$persistenciaDestaque->delete($retirado)) {
                return false;
            }
        }
        return true;
    }

    /**
     * A seção relida do banco com os ids dos produtos destacados; null se deu erro ou não existe.
     */
    private function getComDestaques($persistencia, $id) {
        $secoes = $persistencia->getTodas();
        if ($secoes === null) {
            return null;
        }
        foreach ($secoes as $secao) {
            if ((int) $secao->getId() === (int) $id) {
                return $secao;
            }
        }
        return null;
    }

}
