<?php

namespace Utils;

use const EMAIL_REMETENTE;
use const NOME_REMETENTE;

/**
 * E-mail em texto puro (UTF-8) enviado pela API do Brevo (se configurada) ou pela função mail() do PHP, com o remetente do config.php.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class Mail {

    private $para;
    private $assunto;
    private $mensagem;

    /** Devolve o destinatário. */
    public function getPara() {
        return $this->para;
    }

    /** Define o destinatário e devolve o próprio objeto. */
    public function setPara($para) {
        $this->para = $para;
        return $this;
    }

    /** Devolve o assunto. */
    public function getAssunto() {
        return $this->assunto;
    }

    /** Define o assunto e devolve o próprio objeto. */
    public function setAssunto($assunto) {
        $this->assunto = $assunto;
        return $this;
    }

    /** Devolve o texto da mensagem. */
    public function getMensagem() {
        return $this->mensagem;
    }

    /** Define o texto da mensagem e devolve o próprio objeto. */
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

        if ($this->isUsarApi()) {
            return $this->enviarPelaApi();
        }

        return $this->enviarPeloMail();
    }

    /** Envia pela função mail() do PHP, com o assunto sem quebra de linha (impede injeção de cabeçalhos). */
    private function enviarPeloMail() {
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

    /**
     * Usa a API do provedor só com EMAIL_API_PROVEDOR = "brevo" e EMAIL_API_CHAVE preenchida; senão continua no mail().
     */
    private function isUsarApi() {
        if (!defined("EMAIL_API_PROVEDOR") || !defined("EMAIL_API_CHAVE")) {
            return false;
        }
        return EMAIL_API_PROVEDOR === "brevo" && is_string(EMAIL_API_CHAVE) && trim(EMAIL_API_CHAVE) !== "";
    }

    /**
     * Envia pela API transacional do Brevo; o log leva só o status e o code/message da API, nunca destinatário, corpo ou chave.
     */
    private function enviarPelaApi() {
        $assunto = str_replace(["\r", "\n"], " ", (string) $this->assunto);
        $cliente = new HttpCliente();
        $cliente->setTempoLimite(5, 10);
        $cliente->postJson("https://api.brevo.com/v3/smtp/email", [
            "sender" => ["name" => NOME_REMETENTE, "email" => EMAIL_REMETENTE],
            "to" => [["email" => $this->para]],
            "subject" => $assunto,
            "textContent" => (string) $this->mensagem
        ], [
            "api-key: " . trim(EMAIL_API_CHAVE)
        ]);
        if ($cliente->isErro()) {
            Log::erro("Falha ao enviar e-mail pela API do Brevo: sem resposta do servidor.");
            return false;
        }
        if (!$cliente->isSucesso()) {
            Log::erro("Falha ao enviar e-mail pela API do Brevo: status " . $cliente->getStatus() . "." . $this->descreverErroApi($cliente->getCorpo()));
            return false;
        }
        return true;
    }

    /** Resume o erro da API (code e message mascarada) para o Log; vazio se o corpo não for um objeto. */
    private function descreverErroApi($corpo) {
        $detalhe = "";
        if (is_object($corpo)) {
            if (isset($corpo->code) && is_string($corpo->code)) {
                $detalhe .= " code=" . $corpo->code;
            }
            if (isset($corpo->message) && is_string($corpo->message)) {
                $detalhe .= " message=" . Log::mascarar($corpo->message);
            }
        }
        return $detalhe;
    }

}
