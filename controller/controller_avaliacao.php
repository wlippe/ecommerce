<?php

namespace Controller;

use Model\ModelAvaliacao;
use Model\ModelAuditoria;
use Model\ModelFoto;
use Model\ModelPedido;
use Persistencia\PersistenciaAvaliacao;
use Persistencia\PersistenciaFoto;
use Persistencia\PersistenciaItem;
use Persistencia\PersistenciaPedido;
use Persistencia\PersistenciaProduto;
use Utils\HttpStatus;
use Utils\Pagina;
use Utils\Upload;
use Utils\Validate;

/**
 * Avaliações dos produtos (E54; funcionalidade isolada: ver o bloco "E54" do web.php). Público: lista das aprovadas de um produto.
 * Cliente: avalia item entregue do próprio pedido (nota, comentário em texto puro e até 3 fotos na pasta privada) e corrige
 * enquanto a avaliação não foi publicada. Painel (área avaliações): lista paginada com filtro, detalhe, aprovar ou recusar (com
 * motivo) e responder em público. Nada é excluído: recusar tira da loja.
 * @author Walter Felipe Bachmann
 * @since 01/12/2026
 */
class ControllerAvaliacao extends ControllerPadrao {

    const MENSAGEM_NAO_ENCONTRADA = "Avaliação não encontrada.";
    const MENSAGEM_ITEM_NAO_ENCONTRADO = "Item não encontrado.";
    const MENSAGEM_PRODUTO_NAO_ENCONTRADO = "Produto não encontrado.";
    const MENSAGEM_CONFLITO = "A avaliação mudou; atualize a tela.";
    const MENSAGEM_ERRO = "Não foi possível salvar a avaliação. Tente novamente.";
    const ACAO_APROVAR = "aprovar";
    const ACAO_RECUSAR = "recusar";
    const FILTRO_TODAS = "todas";
    const RESULTADO_OK = 1;
    const RESULTADO_NAO_ENCONTRADO = 2;
    const RESULTADO_RECUSADO = 3;
    const RESULTADO_CONFLITO = 4;
    const RESULTADO_ERRO = 5;

    // Avaliação gravada e criada nesta requisição (201 em vez de 200).
    private $criada = false;

    /**
     * GET público ?id_produto=N&pagina=N: as avaliações aprovadas do produto publicado, da mais recente para a mais antiga, 10 por
     * página, com o autor abreviado, nota, comentário, fotos, resposta da loja e data (nunca e-mail nem id do usuário). Produto
     * inexistente, rascunho ou arquivado = 404.
     */
    public function listar() {
        $idProduto = $this->getQueryInteiro("id_produto");
        if ($idProduto === null || $idProduto < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_PRODUTO_NAO_ENCONTRADO);
            return;
        }
        $persistenciaProduto = new PersistenciaProduto();
        $produto = $persistenciaProduto->getPublicadoPorId($idProduto);
        if ($produto === null) {
            if ($persistenciaProduto->isErro()) {
                $this->responderErroInterno();
                return;
            }
            $this->responderNaoEncontrado(self::MENSAGEM_PRODUTO_NAO_ENCONTRADO);
            return;
        }
        $pagina = new Pagina();
        $pagina->setPagina($this->getQueryInteiro("pagina"));
        $pagina->setPorPagina(ModelAvaliacao::POR_PAGINA_PUBLICA);
        $persistencia = new PersistenciaAvaliacao();
        $avaliacoes = $persistencia->getPublicas($idProduto, $pagina);
        if ($avaliacoes === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderPagina($avaliacoes, $pagina);
    }

    /**
     * Cliente, POST multipart (id_item, nota, comentario?, fotos[], id?, manter[]): sem id cadastra a avaliação do item (201; já
     * avaliado = 422); com id corrige a própria avaliação (200), que volta para a análise. Só item de pedido do cliente já entregue
     * (item de outro cliente ou inexistente = 404; não entregue = 422). Avaliação publicada não se edita (422). Na edição, manter[]
     * são os ids das fotos que continuam (as outras saem) e fotos[] as novas; no total até 3.
     */
    public function salvar() {
        $idItem = $this->getInteiro("id_item");
        $id = $this->getInteiro("id");
        $nota = $this->getInteiro("nota");
        $comentario = $this->getTexto("comentario");
        if ($comentario !== null) {
            $comentario = str_replace(["\r\n", "\r"], "\n", $comentario);
        }
        $manter = [];
        foreach ($this->getListaTexto("manter") as $texto) {
            if (ctype_digit($texto)) {
                $manter[] = (int) $texto;
            }
        }
        $fotos = $this->getRequest()->getArquivos("fotos");

        if ($idItem === null || $idItem < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_ITEM_NAO_ENCONTRADO);
            return;
        }
        $validate = new Validate();
        if (!ModelAvaliacao::isNotaValida($nota)) {
            $validate->addError("nota", "Escolha uma nota de 1 a 5 estrelas.");
        }
        $validate->max("comentario", $comentario, ModelAvaliacao::TAMANHO_COMENTARIO);
        if (count($manter) + count($fotos) > ModelAvaliacao::MAXIMO_FOTOS) {
            $validate->addError("fotos", "Envie até " . ModelAvaliacao::MAXIMO_FOTOS . " fotos.");
        }
        foreach ($fotos as $foto) {
            Upload::validarImagem($foto, $validate, "fotos");
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $this->criada = false;
        $idGravada = null;
        $gravados = [];
        $removidos = [];
        $validate = new Validate();
        $resultado = self::RESULTADO_ERRO;
        $gravou = $this->emTransacao(function () use ($idItem, $id, $nota, $comentario, $manter, $fotos, $validate, &$resultado, &$idGravada, &$gravados, &$removidos) {
            $resultado = $this->gravar($idItem, $id, $nota, $comentario, $manter, $fotos, $validate, $idGravada, $gravados, $removidos);
            return $resultado === self::RESULTADO_OK;
        });
        if (!$gravou && $resultado === self::RESULTADO_OK) {
            $resultado = self::RESULTADO_ERRO;
        }
        if ($resultado !== self::RESULTADO_OK) {
            // Transação desfeita: os arquivos novos não ficam órfãos.
            foreach ($gravados as $nome) {
                Upload::remover(Upload::getDiretorioPrivado(ModelFoto::SUBPASTA_AVALIACAO), $nome);
            }
            $this->responderResultado($resultado, $validate);
            return;
        }
        // Commit feito: só agora saem do disco as fotos que a edição retirou.
        foreach ($removidos as $nome) {
            Upload::remover(Upload::getDiretorioPrivado(ModelFoto::SUBPASTA_AVALIACAO), $nome);
        }
        $persistencia = new PersistenciaAvaliacao();
        $avaliacao = $persistencia->getById($idGravada);
        if ($avaliacao === null || $persistencia->carregarFotos([$avaliacao]) === null) {
            $this->responderErroInterno();
            return;
        }
        if ($this->criada) {
            $this->responderCriado($avaliacao);
            return;
        }
        $this->responderSucesso($avaliacao);
    }

    /**
     * Painel, GET: lista paginada no servidor (pagina, por_pagina, busca por produto, nome ou e-mail do cliente, ordem, direcao).
     * situacao: 1 pendente, 2 aprovada, 3 recusada ou "todas"; sem o parâmetro, só as pendentes. Outro valor = 422.
     */
    public function todas() {
        $pagina = $this->lerPagina(PersistenciaAvaliacao::ORDENS);
        if ($pagina === null) {
            return;
        }
        $situacao = ModelAvaliacao::SITUACAO_PENDENTE;
        $texto = $this->getQueryTexto("situacao");
        if ($texto === self::FILTRO_TODAS) {
            $situacao = null;
        } else if ($texto !== null) {
            $situacao = $this->getQueryInteiro("situacao");
            if ($situacao === null || !isset(ModelAvaliacao::SITUACOES[$situacao])) {
                $this->responderErro("Situação inválida.", HttpStatus::UNPROCESSABLE_ENTITY);
                return;
            }
        }
        $persistencia = new PersistenciaAvaliacao();
        $avaliacoes = $persistencia->getPagina($pagina, $situacao);
        if ($avaliacoes === null) {
            $this->responderErroInterno();
            return;
        }
        foreach ($avaliacoes as $avaliacao) {
            $avaliacao->setVisao(ModelAvaliacao::VISAO_PAINEL);
        }
        $this->responderPagina($avaliacoes, $pagina);
    }

    /**
     * Painel, GET ?id=N: a avaliação com produto, cliente (nome e e-mail), pedido e fotos; 404 se não existe.
     */
    public function detalhe() {
        $id = $this->getQueryInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        $this->responderDetalhe($id, HttpStatus::OK);
    }

    /**
     * Painel, POST (id, acao: aprovar ou recusar, motivo): recusar exige o motivo (até 300; só o cliente e o painel o veem).
     * atualizado_em = o que o painel leu no detalhe: se o cliente editou depois, 409. UPDATE condicional pela situação lida: se outra requisição mudou antes, 409. Audita avaliacao.moderar na mesma transação.
     * Aprovar uma recusada ou recusar uma publicada (tirar da loja) valem; repetir a mesma situação = 422.
     */
    public function moderar() {
        $id = $this->getInteiro("id");
        $acao = $this->getTexto("acao");
        $motivo = $this->getTexto("motivo");
        $atualizadoEm = $this->getTexto("atualizado_em");
        $validate = new Validate();
        $validate->required("id", $id)->required("atualizado_em", $atualizadoEm);
        if ($acao !== self::ACAO_APROVAR && $acao !== self::ACAO_RECUSAR) {
            $validate->addError("acao", "Informe aprovar ou recusar.");
        }
        if ($acao === self::ACAO_RECUSAR) {
            $validate->required("motivo", $motivo)->max("motivo", $motivo, ModelAvaliacao::TAMANHO_MOTIVO);
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }
        $situacao = ModelAvaliacao::SITUACAO_APROVADA;
        if ($acao === self::ACAO_RECUSAR) {
            $situacao = ModelAvaliacao::SITUACAO_RECUSADA;
        } else {
            $motivo = null;
        }

        $validate = new Validate();
        $resultado = self::RESULTADO_ERRO;
        $gravou = $this->emTransacao(function () use ($id, $situacao, $motivo, $atualizadoEm, $validate, &$resultado) {
            $resultado = $this->gravarModeracao($id, $situacao, $motivo, $atualizadoEm, $validate);
            return $resultado === self::RESULTADO_OK;
        });
        if (!$gravou && $resultado === self::RESULTADO_OK) {
            $resultado = self::RESULTADO_ERRO;
        }
        if ($resultado !== self::RESULTADO_OK) {
            $this->responderResultado($resultado, $validate);
            return;
        }
        $this->responderDetalhe($id, HttpStatus::OK);
    }

    /**
     * Painel, POST (id, resposta): resposta pública da loja a uma avaliação aprovada (editável; vazia apaga). Avaliação não
     * publicada = 422; a situação mudou entre a leitura e a gravação = 409. Audita avaliacao.responder (só "alterada").
     */
    public function responder() {
        $id = $this->getInteiro("id");
        $resposta = $this->getTexto("resposta");
        if ($resposta !== null) {
            $resposta = str_replace(["\r\n", "\r"], "\n", $resposta);
        }
        $validate = new Validate();
        $validate->required("id", $id)->max("resposta", $resposta, ModelAvaliacao::TAMANHO_RESPOSTA);
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $validate = new Validate();
        $resultado = self::RESULTADO_ERRO;
        $gravou = $this->emTransacao(function () use ($id, $resposta, $validate, &$resultado) {
            $resultado = $this->gravarResposta($id, $resposta, $validate);
            return $resultado === self::RESULTADO_OK;
        });
        if (!$gravou && $resultado === self::RESULTADO_OK) {
            $resultado = self::RESULTADO_ERRO;
        }
        if ($resultado !== self::RESULTADO_OK) {
            $this->responderResultado($resultado, $validate);
            return;
        }
        $this->responderDetalhe($id, HttpStatus::OK);
    }

    /**
     * Dentro da transação: trava o pedido do item (serializa as avaliações dele), confere o dono e a entrega e cria ou corrige a
     * avaliação com as fotos. Os nomes dos arquivos gravados e dos retirados voltam por referência para o commit ou o desfazer.
     */
    private function gravar($idItem, $id, $nota, $comentario, $manter, $fotos, $validate, &$idGravada, &$gravados, &$removidos) {
        $persistenciaItem = new PersistenciaItem();
        $item = $persistenciaItem->getById($idItem);
        if ($item === null) {
            if ($persistenciaItem->isErro()) {
                return self::RESULTADO_ERRO;
            }
            return self::RESULTADO_NAO_ENCONTRADO;
        }
        $persistenciaPedido = new PersistenciaPedido();
        $pedido = $persistenciaPedido->bloquear($item->getIdPedido());
        if ($pedido === null) {
            if ($persistenciaPedido->isErro()) {
                return self::RESULTADO_ERRO;
            }
            return self::RESULTADO_NAO_ENCONTRADO;
        }
        if ((int) $pedido->getIdUsuario() !== (int) $this->getIdUsuarioLogado()) {
            return self::RESULTADO_NAO_ENCONTRADO;
        }
        $entregue = (int) $pedido->getSituacao() === ModelPedido::SITUACAO_CONCLUIDO && (int) $pedido->getEnvioSituacao() === ModelPedido::ENVIO_ENTREGUE;
        if (!$entregue) {
            $validate->addError("item", "Você pode avaliar o produto depois que o pedido for entregue.");
            return self::RESULTADO_RECUSADO;
        }
        if ($item->getIdProduto() === null) {
            $validate->addError("item", "Este produto não está mais no cadastro da loja e não pode ser avaliado.");
            return self::RESULTADO_RECUSADO;
        }

        $persistencia = new PersistenciaAvaliacao();
        $existente = $persistencia->getByItem($idItem);
        if ($existente === null && $persistencia->isErro()) {
            return self::RESULTADO_ERRO;
        }
        $persistenciaFoto = new PersistenciaFoto();
        if ($id === null) {
            if ($existente !== null) {
                $validate->addError("item", "Este item já foi avaliado. Edite a avaliação existente.");
                return self::RESULTADO_RECUSADO;
            }
            $avaliacao = new ModelAvaliacao();
            $avaliacao->setIdItem((int) $idItem)->setIdProduto((int) $item->getIdProduto())->setIdUsuario((int) $this->getIdUsuarioLogado());
            $avaliacao->setNota($nota)->setComentario($comentario)->setSituacao(ModelAvaliacao::SITUACAO_PENDENTE);
            if ($persistencia->insere($avaliacao) === null) {
                if ($persistencia->isDuplicidade()) {
                    $validate->addError("item", "Este item já foi avaliado. Edite a avaliação existente.");
                    return self::RESULTADO_RECUSADO;
                }
                return self::RESULTADO_ERRO;
            }
            $this->criada = true;
            $idGravada = (int) $avaliacao->getId();
            $atuais = [];
        } else {
            if ($existente === null || (int) $existente->getId() !== (int) $id) {
                return self::RESULTADO_NAO_ENCONTRADO;
            }
            if (!$existente->isEditavel()) {
                $validate->addError("avaliacao", "Uma avaliação publicada não pode ser alterada.");
                return self::RESULTADO_RECUSADO;
            }
            $atuais = $persistenciaFoto->getAgrupadasPorAvaliacao([$id]);
            if ($atuais === null) {
                return self::RESULTADO_ERRO;
            }
            if (isset($atuais[(int) $id])) {
                $atuais = $atuais[(int) $id];
            } else {
                $atuais = [];
            }
            $linhas = $persistencia->editar($existente, $nota, $comentario);
            if ($linhas === null) {
                return self::RESULTADO_ERRO;
            }
            if ($linhas < 1) {
                return self::RESULTADO_CONFLITO;
            }
            $idGravada = (int) $id;
        }
        $resultado = $this->sincronizarFotos($idGravada, $atuais, $manter, $fotos, $validate, $gravados, $removidos);
        if ($resultado === self::RESULTADO_OK && $id !== null && $persistencia->tocar($idGravada) === null) {
            return self::RESULTADO_ERRO;
        }
        return $resultado;
    }

    /**
     * Fotos da avaliação: o que continua (manter[], só ids da própria avaliação) fica com o mesmo id; as retiradas são apagadas do
     * banco (o arquivo, depois do commit) e as novas são gravadas na pasta privada com nome aleatório. Até 3 no total.
     */
    private function sincronizarFotos($idAvaliacao, $atuais, $manter, $fotos, $validate, &$gravados, &$removidos) {
        $persistenciaFoto = new PersistenciaFoto();
        $idsAtuais = [];
        foreach ($atuais as $foto) {
            $idsAtuais[(int) $foto->getId()] = $foto;
        }
        foreach ($manter as $idMantido) {
            if (!isset($idsAtuais[$idMantido])) {
                $validate->addError("fotos", "Foto inválida.");
                return self::RESULTADO_RECUSADO;
            }
        }
        foreach ($idsAtuais as $idFoto => $foto) {
            if (in_array($idFoto, $manter, true)) {
                continue;
            }
            if (!$persistenciaFoto->delete($foto)) {
                return self::RESULTADO_ERRO;
            }
            $removidos[] = $foto->getArquivo();
        }
        foreach ($fotos as $arquivo) {
            $nome = Upload::salvarImagem($arquivo, Upload::getDiretorioPrivado(ModelFoto::SUBPASTA_AVALIACAO));
            if ($nome === null) {
                return self::RESULTADO_ERRO;
            }
            $gravados[] = $nome;
            $foto = new ModelFoto();
            $foto->setIdAvaliacao((int) $idAvaliacao)->setArquivo($nome);
            if ($persistenciaFoto->insere($foto) === null) {
                return self::RESULTADO_ERRO;
            }
        }
        return self::RESULTADO_OK;
    }

    /**
     * Dentro da transação: leva a avaliação à nova situação por UPDATE condicional e audita (só o que mudou).
     */
    private function gravarModeracao($id, $situacao, $motivo, $atualizadoEm, $validate) {
        $persistencia = new PersistenciaAvaliacao();
        $lida = $persistencia->getById($id);
        if ($lida === null) {
            if ($persistencia->isErro()) {
                return self::RESULTADO_ERRO;
            }
            return self::RESULTADO_NAO_ENCONTRADO;
        }
        if ((string) $lida->getAtualizadoEm() !== (string) $atualizadoEm) {
            return self::RESULTADO_CONFLITO;
        }
        if ((int) $lida->getSituacao() === $situacao) {
            $validate->addError("acao", "A avaliação já está " . strtolower(ModelAvaliacao::SITUACOES[$situacao]) . ".");
            return self::RESULTADO_RECUSADO;
        }
        $antes = $lida->getRecorteModeracaoAuditoria();
        $nova = clone $lida;
        $nova->setSituacao($situacao)->setMotivo($motivo);
        $linhas = $persistencia->moderar($lida, $situacao, $motivo, $atualizadoEm);
        if ($linhas === null) {
            return self::RESULTADO_ERRO;
        }
        if ($linhas < 1) {
            return self::RESULTADO_CONFLITO;
        }
        if (!$this->auditarAlteracao(ModelAuditoria::AVALIACAO_MODERAR, ModelAuditoria::ENTIDADE_AVALIACAO, $lida->getId(), $antes, $nova->getRecorteModeracaoAuditoria())) {
            return self::RESULTADO_ERRO;
        }
        return self::RESULTADO_OK;
    }

    /**
     * Dentro da transação: grava a resposta pública (só de avaliação aprovada) e audita. Mesma resposta que já está = nada a gravar.
     */
    private function gravarResposta($id, $resposta, $validate) {
        $persistencia = new PersistenciaAvaliacao();
        $lida = $persistencia->getById($id);
        if ($lida === null) {
            if ($persistencia->isErro()) {
                return self::RESULTADO_ERRO;
            }
            return self::RESULTADO_NAO_ENCONTRADO;
        }
        if (!$lida->isAprovada()) {
            $validate->addError("id", "Aprove a avaliação antes de responder.");
            return self::RESULTADO_RECUSADO;
        }
        if ($lida->getResposta() === $resposta) {
            return self::RESULTADO_OK;
        }
        $linhas = $persistencia->responder($id, $resposta);
        if ($linhas === null) {
            return self::RESULTADO_ERRO;
        }
        if ($linhas < 1) {
            return self::RESULTADO_CONFLITO;
        }
        if (!$this->auditar(ModelAuditoria::AVALIACAO_RESPONDER, ModelAuditoria::ENTIDADE_AVALIACAO, $lida->getId(), null, $lida->getRecorteRespostaAuditoria())) {
            return self::RESULTADO_ERRO;
        }
        return self::RESULTADO_OK;
    }

    /**
     * Responde o detalhe do painel (com as fotos) da avaliação, ou o erro certo se sumiu ou o banco falhou.
     */
    private function responderDetalhe($id, $status) {
        $persistencia = new PersistenciaAvaliacao();
        $avaliacao = $persistencia->getDetalhe($id);
        if ($avaliacao === null) {
            if ($persistencia->isErro()) {
                $this->responderErroInterno();
                return;
            }
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        $avaliacao->setVisao(ModelAvaliacao::VISAO_PAINEL);
        $this->responderSucesso($avaliacao, $status);
    }

    /**
     * Traduz o resultado de uma gravação que não deu certo na resposta HTTP.
     */
    private function responderResultado($resultado, $validate) {
        if ($resultado === self::RESULTADO_NAO_ENCONTRADO) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        if ($resultado === self::RESULTADO_RECUSADO) {
            $this->responderErroValidacao($validate);
            return;
        }
        if ($resultado === self::RESULTADO_CONFLITO) {
            $this->responderErro(self::MENSAGEM_CONFLITO, HttpStatus::CONFLICT);
            return;
        }
        $this->responderErro(self::MENSAGEM_ERRO, HttpStatus::INTERNAL_SERVER_ERROR);
    }

}
