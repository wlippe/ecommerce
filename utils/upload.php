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

    // Endereço público das imagens enviadas; os arquivos ficam em DIR_UPLOADS (config.php), fora da pasta do Git.
    const URL_BASE = "/uploads";
    const PASTA_PADRAO = "/uploads";
    const PADRAO_URL = "#^/uploads/(produto|logo)/([a-f0-9]{32}\.(jpg|png|webp))$#";
    const TIPOS_ENTREGA = [
        "jpg" => "image/jpeg",
        "png" => "image/png",
        "webp" => "image/webp"
    ];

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
     * Pasta no disco de um endereço público ("/uploads/produto" → DIR_UPLOADS . "/produto").
     * Sem DIR_UPLOADS no config.php, usa uploads/ na raiz do site (bloqueada pelo .htaccess).
     */
    public static function getDiretorio($pastaUrl) {
        $base = DIR_ROOT . self::PASTA_PADRAO;
        if (defined("DIR_UPLOADS")) {
            $base = constant("DIR_UPLOADS");
        }
        return rtrim($base, "/\\") . substr($pastaUrl, strlen(self::URL_BASE));
    }

    /**
     * Entrega a imagem pedida por /uploads/... a partir de DIR_UPLOADS. Só aceita nomes gerados pelo servidor
     * (32 hex + extensão de imagem) das pastas conhecidas; fora disso retorna false e a requisição segue para as rotas.
     */
    public static function entregar() {
        $request = new HttpRequest();
        $metodo = $request->getMetodo();
        if ($metodo !== "GET" && $metodo !== "HEAD") {
            return false;
        }
        if (preg_match(self::PADRAO_URL, $request->getCaminho(), $partes) !== 1) {
            return false;
        }

        $arquivo = self::getDiretorio(self::URL_BASE . "/" . $partes[1]) . "/" . $partes[2];
        if (!is_file($arquivo)) {
            return false;
        }

        // O nome é aleatório e o conteúdo nunca muda, então o navegador pode guardar por um ano.
        header("Content-Type: " . self::TIPOS_ENTREGA[$partes[3]]);
        header("Content-Length: " . filesize($arquivo));
        header("Cache-Control: public, max-age=31536000, immutable");
        header("X-Content-Type-Options: nosniff");
        if ($metodo === "GET") {
            readfile($arquivo);
        }
        return true;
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
