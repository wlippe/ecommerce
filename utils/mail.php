<?php

namespace Utils;

use const EMAIL_REMETENTE;
use const NOME_REMETENTE;

/**
 * E-mail em texto puro (UTF-8) enviado pela função mail() do PHP, com o remetente do config.php.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class Mail {

    private $para;
    private $assunto;
    private $mensagem;

    public function getPara() {
        return $this->para;
    }

    public function setPara($para) {
        $this->para = $para;
        return $this;
    }

    public function getAssunto() {
        return $this->assunto;
    }

    public function setAssunto($assunto) {
        $this->assunto = $assunto;
        return $this;
    }

    public function getMensagem() {
        return $this->mensagem;
    }

    public function setMensagem($mensagem) {
        $this->mensagem = $mensagem;
        return $this;
    }

    /**
     * Envia o e-mail; retorna false (e registra no Log, sem o endereço do destinatário) se ele for inválido ou o envio falhar.
     * Destinatário validado e assunto sem quebra de linha impedem injeção de cabeçalhos.
     */
    public function enviar() {
        if (filter_var($this->para, FILTER_VALIDATE_EMAIL) === false) {
            Log::erro("E-mail não enviado: destinatário inválido.");
            return false;
        }

        $assunto = mb_encode_mimeheader(str_replace(["\r", "\n"], "", (string) $this->assunto), "UTF-8");
        $cabecalhos = [
            "From" => mb_encode_mimeheader(NOME_REMETENTE, "UTF-8") . " <" . EMAIL_REMETENTE . ">",
            "MIME-Version" => "1.0",
            "Content-Type" => "text/plain; charset=UTF-8",
            "Content-Transfer-Encoding" => "8bit"
        ];
        // O @ impede o aviso do mail() de ser exibido junto da resposta (EXIBIR_ERROS); o motivo vai para o Log.
        error_clear_last();
        if (!@mail($this->para, $assunto, (string) $this->mensagem, $cabecalhos, "-f" . EMAIL_REMETENTE)) {
            $erro = error_get_last();
            $motivo = "confira a configuração de envio do PHP";
            if ($erro !== null) {
                $motivo = $erro["message"];
            }
            Log::erro("Falha ao enviar e-mail: " . $motivo);
            return false;
        }
        return true;
    }

}
