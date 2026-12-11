<?php

namespace Utils;

/**
 * Monta e envia um arquivo CSV para o Excel brasileiro: UTF-8 com BOM, separador ";", linhas com CRLF, texto sempre entre
 * aspas duplas (aspas internas dobradas) e números decimais com vírgula. Texto que começaria uma fórmula (=, +, -, @, tab ou CR)
 * ganha um apóstrofo na frente, para o Excel não executá-lo. Cada célula é int, float (número) ou texto; null sai vazio.
 * @author Walter Felipe Bachmann
 * @since 09/11/2026
 */
class Csv {

    const BOM = "\xEF\xBB\xBF";
    const SEPARADOR = ";";
    const FIM_LINHA = "\r\n";
    const CONTENT_TYPE = "text/csv; charset=utf-8";
    const INICIOS_FORMULA = ["=", "+", "-", "@", "\t", "\r"];

    private $linhas = [];

    /**
     * Acrescenta uma linha (lista de células: texto, int, float ou null).
     */
    public function adicionarLinha($celulas) {
        $linha = [];
        foreach ($celulas as $celula) {
            $linha[] = self::formatarCelula($celula);
        }
        $this->linhas[] = implode(self::SEPARADOR, $linha);
        return $this;
    }

    /**
     * O arquivo inteiro: BOM e as linhas, cada uma terminada em CRLF.
     */
    public function toString() {
        $texto = self::BOM;
        foreach ($this->linhas as $linha) {
            $texto .= $linha . self::FIM_LINHA;
        }
        return $texto;
    }

    /**
     * Data e hora do banco no formato do Excel brasileiro ("2026-11-09 14:30:00" vira "09/11/2026 14:30"); vazio se não houver.
     */
    public static function formatarDataHora($dataHora) {
        if ($dataHora === null) {
            return null;
        }
        $texto = DateUtils::paraExibicao($dataHora);
        if ($texto === "") {
            return null;
        }
        return $texto;
    }

    /**
     * Envia o arquivo como download (o nome só mantém letras, números, ponto, hífen e sublinhado). Descarta a saída pendente
     * do buffer do Ambiente para o corpo ser só o CSV; os cabeçalhos de segurança do Ambiente já foram enviados.
     */
    public function enviar($nomeArquivo) {
        $nome = preg_replace("/[^A-Za-z0-9._-]/", "", (string) $nomeArquivo);
        $corpo = $this->toString();
        if (ob_get_level() > 0) {
            ob_clean();
        }
        if (!headers_sent()) {
            http_response_code(HttpStatus::OK);
            header("Content-Type: " . self::CONTENT_TYPE);
            header("Content-Disposition: attachment; filename=\"" . $nome . "\"");
            header("Content-Length: " . strlen($corpo));
            header("Cache-Control: no-store");
        }
        echo $corpo;
    }

    /** Converte uma célula em texto do CSV: vazio, inteiro, decimal com vírgula ou texto entre aspas (neutralizando fórmula). */
    private static function formatarCelula($celula) {
        if ($celula === null) {
            return "";
        }
        if (is_int($celula)) {
            return (string) $celula;
        }
        if (is_float($celula)) {
            return number_format($celula, 2, ",", "");
        }
        $texto = (string) $celula;
        if ($texto !== "" && in_array($texto[0], self::INICIOS_FORMULA, true)) {
            $texto = "'" . $texto;
        }
        return "\"" . str_replace("\"", "\"\"", $texto) . "\"";
    }

}
