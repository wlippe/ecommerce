<?php

namespace Model;

use JsonSerializable;
use ReturnTypeWillChange;

/**
 * Incidente de segurança (LGPD): quando ocorreu, o que houve, os dados afetados, as medidas tomadas e as datas das
 * comunicações à ANPD e aos titulares (NULL = não comunicado). autor é o nome de quem registrou (lido do usuário; não é coluna).
 * @author Walter Felipe Bachmann
 * @since 28/11/2026
 */
class ModelIncidente implements JsonSerializable {

    const TAMANHO_DESCRICAO = 2000;
    const TAMANHO_DADOS = 500;
    const TAMANHO_MEDIDAS = 2000;

    private $id;
    private $ocorridoEm;
    private $descricao;
    private $dados;
    private $medidas;
    private $anpdEm;
    private $titularesEm;
    private $idUsuario;
    private $criadoEm;
    private $atualizadoEm;
    private $autor;

    /** Retorna o id do registro. */
    public function getId() {
        return $this->id;
    }

    /** Define o id do registro. */
    public function setId($id) {
        $this->id = $id;
        return $this;
    }

    /** Retorna a data e hora em que o incidente ocorreu. */
    public function getOcorridoEm() {
        return $this->ocorridoEm;
    }

    /** Define a data e hora em que o incidente ocorreu. */
    public function setOcorridoEm($ocorridoEm) {
        $this->ocorridoEm = $ocorridoEm;
        return $this;
    }

    /** Retorna a descrição curta do registro. */
    public function getDescricao() {
        return $this->descricao;
    }

    /** Define a descrição curta do registro. */
    public function setDescricao($descricao) {
        $this->descricao = $descricao;
        return $this;
    }

    /** Retorna os dados afetados no incidente. */
    public function getDados() {
        return $this->dados;
    }

    /** Define os dados afetados no incidente. */
    public function setDados($dados) {
        $this->dados = $dados;
        return $this;
    }

    /** Retorna as medidas tomadas após o incidente. */
    public function getMedidas() {
        return $this->medidas;
    }

    /** Define as medidas tomadas após o incidente. */
    public function setMedidas($medidas) {
        $this->medidas = $medidas;
        return $this;
    }

    /** Retorna a data da comunicação do incidente à ANPD. */
    public function getAnpdEm() {
        return $this->anpdEm;
    }

    /** Define a data da comunicação do incidente à ANPD. */
    public function setAnpdEm($anpdEm) {
        $this->anpdEm = $anpdEm;
        return $this;
    }

    /** Retorna a data da comunicação do incidente aos titulares. */
    public function getTitularesEm() {
        return $this->titularesEm;
    }

    /** Define a data da comunicação do incidente aos titulares. */
    public function setTitularesEm($titularesEm) {
        $this->titularesEm = $titularesEm;
        return $this;
    }

    /** Retorna o id do usuário. */
    public function getIdUsuario() {
        return $this->idUsuario;
    }

    /** Define o id do usuário. */
    public function setIdUsuario($idUsuario) {
        $this->idUsuario = $idUsuario;
        return $this;
    }

    /** Retorna a data e hora de criação (AAAA-MM-DD HH:MM:SS). */
    public function getCriadoEm() {
        return $this->criadoEm;
    }

    /** Define a data e hora de criação (AAAA-MM-DD HH:MM:SS). */
    public function setCriadoEm($criadoEm) {
        $this->criadoEm = $criadoEm;
        return $this;
    }

    /** Retorna a data e hora da última alteração (AAAA-MM-DD HH:MM:SS). */
    public function getAtualizadoEm() {
        return $this->atualizadoEm;
    }

    /** Define a data e hora da última alteração (AAAA-MM-DD HH:MM:SS). */
    public function setAtualizadoEm($atualizadoEm) {
        $this->atualizadoEm = $atualizadoEm;
        return $this;
    }

    /** Retorna o usuário que gerou o registro. */
    public function getAutor() {
        return $this->autor;
    }

    /** Define o usuário que gerou o registro. */
    public function setAutor($autor) {
        $this->autor = $autor;
        return $this;
    }

    /**
     * Recorte para a auditoria (mapa campo => valor): quando ocorreu e as datas de comunicação. Nunca os textos longos.
     */
    public function getRecorteAuditoria() {
        return [
            "ocorridoEm" => substr((string) $this->ocorridoEm, 0, 16),
            "anpd" => $this->descreverComunicacao($this->anpdEm),
            "titulares" => $this->descreverComunicacao($this->titularesEm)
        ];
    }

    /** Texto da comunicação à ANPD ou aos titulares: "Comunicado em <data>" ou "Não comunicado". */
    private function descreverComunicacao($data) {
        if ($data === null || $data === "") {
            return "Não comunicado";
        }
        return "Comunicado em " . $data;
    }

    /**
     * Formato da API (datas como o banco guarda).
     */
    #[ReturnTypeWillChange]
    public function jsonSerialize() {
        return [
            "id" => (int) $this->id,
            "ocorridoEm" => $this->ocorridoEm,
            "descricao" => $this->descricao,
            "dados" => $this->dados,
            "medidas" => $this->medidas,
            "anpdEm" => $this->anpdEm,
            "titularesEm" => $this->titularesEm,
            "autor" => $this->autor,
            "criadoEm" => $this->criadoEm,
            "atualizadoEm" => $this->atualizadoEm
        ];
    }

}
