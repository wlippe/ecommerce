<?php

namespace Controller;

use Model\ModelModelagem;
use Persistencia\PersistenciaModelagem;

/**
 * API das modelagens (tipo de corte: T-shirt, Oversize...), nome até 30 caracteres.
 * @author Walter Felipe Bachmann
 * @since 02/11/2026
 */
class ControllerModelagem extends ControllerAtributo {

    const TAMANHO_NOME = 30;

    /**
     * Persistência das modelagens.
     */
    protected function getPersistencia() {
        return new PersistenciaModelagem();
    }

    /**
     * Cria um model de modelagem vazio.
     */
    protected function criarModel() {
        return new ModelModelagem();
    }

    /**
     * Tamanho máximo do nome da modelagem.
     */
    protected function getTamanhoMaximoNome() {
        return self::TAMANHO_NOME;
    }

    /**
     * Rótulo usado nas mensagens de erro (artigo incluído).
     */
    protected function getRotulo() {
        return "uma modelagem";
    }

    /**
     * Guia de medidas (texto puro, até 3000 caracteres, quebras de linha em LF); a tela envia sempre, vazio apaga.
     */
    protected function preencherModel($model, $validate, $novo) {
        $guia = $this->getTexto("guia");
        if ($guia !== null) {
            $guia = str_replace(["\r\n", "\r"], "\n", $guia);
            $validate->max("guia", $guia, ModelModelagem::TAMANHO_GUIA);
        }
        $model->setGuia($guia);
    }

}
