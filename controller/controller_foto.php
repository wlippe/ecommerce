<?php

namespace Controller;

use Model\ModelFoto;
use Model\ModelUsuario;
use Persistencia\PersistenciaAvaliacao;
use Persistencia\PersistenciaDevolucao;
use Persistencia\PersistenciaFoto;
use Utils\HttpStatus;
use Utils\Upload;

/**
 * Fotos das devoluções e trocas (E45) e das avaliações (E54): ficam numa pasta privada fora de public/ e só saem por aqui. A da
 * devolução, para o cliente que fez a solicitação ou para um administrador (outro cliente recebe 404: não revela que a foto
 * existe). A da avaliação aprovada é pública; pendente ou recusada, só para o autor ou um administrador (os outros recebem 404).
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ControllerFoto extends ControllerPadrao {

    const MENSAGEM_NAO_ENCONTRADA = "Foto não encontrada.";

    /**
     * GET ?id=N: entrega a imagem (tipo lido do conteúdo, nunca da extensão), sem cache e só inline. Sem login 401; foto de outro
     * cliente, inexistente ou com o arquivo ausente 404.
     */
    public function exibir() {
        $usuario = ControllerPadrao::getUsuarioLogado();
        if ($usuario === null) {
            $this->responderErro("Entre na sua conta para ver a foto.", HttpStatus::UNAUTHORIZED);
            return;
        }
        $id = $this->getQueryInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        $persistencia = new PersistenciaFoto();
        $foto = $persistencia->getById($id);
        if ($foto === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        $persistenciaDevolucao = new PersistenciaDevolucao();
        $devolucao = null;
        if ($foto !== null && !$foto->isAvaliacao()) {
            $devolucao = $persistenciaDevolucao->getById($foto->getIdDevolucao());
        }
        if ($foto === null || $devolucao === null || !$this->podeVer($usuario, $devolucao)) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        $caminho = Upload::getDiretorioPrivado(ModelFoto::SUBPASTA) . "/" . basename((string) $foto->getArquivo());
        $info = false;
        if (is_file($caminho)) {
            $info = @getimagesize($caminho);
        }
        if ($info === false || !isset(Upload::TIPOS_IMAGEM[$info["mime"]])) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        $this->enviarArquivo($caminho, $info["mime"], "no-store");
    }

    /**
     * E54, GET ?id=N (rota pública): foto de avaliação. Aprovada = qualquer visitante, com cache curto; pendente ou recusada = só
     * o autor ou um administrador logado. Foto inexistente, de devolução, sem permissão ou com o arquivo ausente = 404.
     */
    public function exibirAvaliacao() {
        $id = $this->getQueryInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        $persistencia = new PersistenciaFoto();
        $foto = $persistencia->getById($id);
        if ($foto === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        $avaliacao = null;
        if ($foto !== null && $foto->isAvaliacao()) {
            $persistenciaAvaliacao = new PersistenciaAvaliacao();
            $avaliacao = $persistenciaAvaliacao->getById($foto->getIdAvaliacao());
        }
        if ($avaliacao === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        $cache = "public, max-age=300";
        if (!$avaliacao->isAprovada()) {
            $usuario = ControllerPadrao::getUsuarioLogado();
            $pode = $usuario !== null && ($usuario->isAdmin() || ($usuario->isCliente() && (int) $avaliacao->getIdUsuario() === (int) $usuario->getId()));
            if (!$pode) {
                $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
                return;
            }
            $cache = "no-store";
        }
        $caminho = Upload::getDiretorioPrivado(ModelFoto::SUBPASTA_AVALIACAO) . "/" . basename((string) $foto->getArquivo());
        $info = false;
        if (is_file($caminho)) {
            $info = @getimagesize($caminho);
        }
        if ($info === false || !isset(Upload::TIPOS_IMAGEM[$info["mime"]])) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADA);
            return;
        }
        $this->enviarArquivo($caminho, $info["mime"], $cache);
    }

    /**
     * O administrador vê qualquer foto; o cliente, só as da própria devolução.
     */
    private function podeVer($usuario, $devolucao) {
        if ($usuario->isAdmin()) {
            return true;
        }
        return $usuario->isCliente() && (int) $devolucao->getIdUsuario() === (int) $usuario->getId();
    }

    /**
     * Envia o arquivo como imagem inline, descartando o buffer; no-store (foto de devolução ou avaliação ainda não publicada) para o navegador não guardar a foto de outra conta.
     */
    private function enviarArquivo($caminho, $mime, $cache) {
        if (ob_get_level() > 0) {
            ob_clean();
        }
        if (!headers_sent()) {
            http_response_code(HttpStatus::OK);
            header("Content-Type: " . $mime);
            header("X-Content-Type-Options: nosniff");
            header("Content-Disposition: inline; filename=\"foto." . Upload::TIPOS_IMAGEM[$mime] . "\"");
            header("Content-Length: " . filesize($caminho));
            header("Cache-Control: " . $cache);
        }
        readfile($caminho);
    }

}
