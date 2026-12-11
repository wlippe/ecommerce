<?php

namespace Utils;

use const DIR_ROOT;

/**
 * Validação e gravação de imagens enviadas: confere o tipo real do conteúdo, o tamanho
 * e grava com nome gerado pelo servidor (o nome original nunca é usado).
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class Upload {

    const TAMANHO_MAXIMO = 5242880;
    const TIPOS_IMAGEM = [
        "image/jpeg" => "jpg",
        "image/png" => "png",
        "image/webp" => "webp"
    ];

    /**
     * Confere se é imagem JPG, PNG ou WEBP de até 5 MB; se não for, adiciona o erro no campo do Validate.
     */
    public static function validarImagem($arquivo, $validate, $campo) {
        if ($arquivo->isTamanhoExcedido()) {
            $validate->addError($campo, "A imagem " . self::getNomeExibicao($arquivo) . " passa do limite de 5 MB.");
            return false;
        }
        if (!$arquivo->isRecebido()) {
            $validate->addError($campo, "Não foi possível receber a imagem " . self::getNomeExibicao($arquivo) . ".");
            return false;
        }
        if ((int) $arquivo->getTamanho() > self::TAMANHO_MAXIMO) {
            $validate->addError($campo, "A imagem " . self::getNomeExibicao($arquivo) . " passa do limite de 5 MB.");
            return false;
        }
        if (self::getExtensaoImagem($arquivo) === null) {
            $validate->addError($campo, "O arquivo " . self::getNomeExibicao($arquivo) . " não é uma imagem JPG, PNG ou WEBP.");
            return false;
        }
        return true;
    }

    /**
     * Move a imagem (já validada) para o diretório com nome aleatório; retorna o nome gerado ou null se falhar.
     */
    public static function salvarImagem($arquivo, $diretorio) {
        $extensao = self::getExtensaoImagem($arquivo);
        if ($extensao === null || !$arquivo->isRecebido()) {
            return null;
        }
        if (!is_dir($diretorio)) {
            mkdir($diretorio, 0755, true);
        }

        $nome = Criptografia::gerarToken(16) . "." . $extensao;
        if (!move_uploaded_file($arquivo->getCaminhoTemporario(), $diretorio . "/" . $nome)) {
            Log::erro("Falha ao mover o upload para $diretorio/$nome");
            return null;
        }
        chmod($diretorio . "/" . $nome, 0644);
        return $nome;
    }

    /**
     * Pasta no disco das imagens de uma subpasta ("/produto", "/logo") no ambiente atual (produção ou desenvolvimento).
     */
    public static function getDiretorio($subpasta) {
        return DIR_ROOT . Ambiente::getPastaUploads() . $subpasta;
    }

    /**
     * Pasta no disco dos arquivos privados de uma subpasta ("/foto") no ambiente atual, fora de public/.
     */
    public static function getDiretorioPrivado($subpasta) {
        return DIR_ROOT . Ambiente::getPastaArquivos() . $subpasta;
    }

    /**
     * Endereço público da imagem no ambiente atual: "<pasta de uploads>/<subpasta>/<arquivo>".
     */
    public static function getUrl($subpasta, $arquivo) {
        return Ambiente::getPastaUploads() . $subpasta . "/" . basename((string) $arquivo);
    }

    /**
     * Apaga o arquivo do diretório; basename impede sair da pasta com "../".
     */
    public static function remover($diretorio, $nome) {
        $caminho = $diretorio . "/" . basename((string) $nome);
        if (is_file($caminho)) {
            unlink($caminho);
        }
    }

    /**
     * Lê o tipo pelo conteúdo do arquivo (não pela extensão nem pelo tipo informado pelo navegador).
     */
    private static function getExtensaoImagem($arquivo) {
        $info = @getimagesize($arquivo->getCaminhoTemporario());
        if ($info === false || !isset(self::TIPOS_IMAGEM[$info["mime"]])) {
            return null;
        }
        return self::TIPOS_IMAGEM[$info["mime"]];
    }

    /**
     * Nome original só para mensagens, escapado para não injetar HTML.
     */
    private static function getNomeExibicao($arquivo) {
        return "\"" . htmlspecialchars(basename((string) $arquivo->getNomeOriginal()), ENT_QUOTES, "UTF-8") . "\"";
    }

}
