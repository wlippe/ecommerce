<?php

namespace Controller;

use Model\ModelAuditoria;
use Model\ModelCupom;
use Persistencia\PersistenciaCupom;
use Persistencia\PersistenciaPedido;
use Persistencia\PersistenciaResgate;
use Persistencia\PersistenciaCarrinho;
use Utils\DateUtils;
use Utils\Dinheiro;
use Utils\HttpStatus;
use Utils\Validate;

/**
 * Cupons de desconto (E52; funcionalidade isolada). Loja: validar devolve a prévia do desconto sobre o carrinho atual (o valor é
 * só para a tela; o pedido confere tudo de novo com o cupom travado, por conferir). Painel (Dono): lista paginada com os usos
 * e a situação, salvar (sem id cadastra; com id altera o próprio registro), remover (cupom com resgate: 409) e os resgates.
 * @author Walter Felipe Bachmann
 * @since 30/11/2026
 */
class ControllerCupom extends ControllerPadrao {

    const CAMPO = "cupom";
    const MENSAGEM_NAO_ENCONTRADO = "Cupom não encontrado.";
    const MENSAGEM_INATIVO = "Este cupom não está ativo.";
    const MENSAGEM_ESGOTADO = "Este cupom esgotou.";
    const MENSAGEM_PRIMEIRA_COMPRA = "Este cupom vale só para a primeira compra.";
    const MENSAGEM_LIMITE_CLIENTE = "Você já usou este cupom o máximo de vezes permitido.";
    const MENSAGEM_PROMOCAO = "As promoções do seu carrinho já dão um desconto maior que este cupom.";
    const MENSAGEM_CARRINHO_VAZIA = "Seu carrinho está vazio.";
    const MENSAGEM_EM_USO = "Este cupom já foi usado em pedidos e não pode ser excluído. Desative-o.";
    const MENSAGEM_CODIGO_REPETIDO = "Já existe um cupom com este código.";

    /**
     * POST (público + CSRF): codigo. Prévia do cupom sobre os itens disponíveis do carrinho (da conta ou do cookie): 200 com o
     * desconto calculado, ou 422 em "cupom" com o motivo (carrinho vazio vai em "carrinho"). Primeira compra e limite por cliente
     * só são conferidos com o cliente logado (o pedido exige login e confere de novo).
     */
    public function validar() {
        $validate = new Validate();
        $cupom = $this->lerCupom($validate);
        if ($cupom === null) {
            if ($validate->check()) {
                $this->responderErroInterno();
                return;
            }
            $this->responderErroValidacao($validate);
            return;
        }

        $itens = $this->carregarItensCarrinho();
        if ($itens === null) {
            $this->responderErroInterno();
            return;
        }
        $disponiveis = [];
        $bruto = 0;
        $cobrado = 0;
        foreach ($itens as $item) {
            if ($item->isDisponivel()) {
                $disponiveis[] = $item;
                $bruto += $item->getSubtotalNormalCentavos();
                $cobrado += $item->getSubtotalCentavos();
            }
        }
        // Promoções automáticas (E53): o cobrado já leva o desconto delas (a mesma conta do carrinho e do pedido).
        $controllerPromocao = new ControllerPromocao();
        $desconto = $controllerPromocao->aplicar($disponiveis);
        if ($desconto === null) {
            $this->responderErroInterno();
            return;
        }
        $cobrado -= $desconto->getTotalCentavos();
        if ($cobrado < 1) {
            $validate->addError("carrinho", self::MENSAGEM_CARRINHO_VAZIA);
            $this->responderErroValidacao($validate);
            return;
        }

        $idUsuario = null;
        $usuario = self::getUsuarioLogado();
        if ($usuario !== null && $usuario->isCliente()) {
            $idUsuario = (int) $usuario->getId();
        }
        $conferido = $this->conferir($cupom, $idUsuario, $bruto, $cobrado, false, $validate);
        if ($conferido === null) {
            $this->responderErroInterno();
            return;
        }
        if (!$conferido) {
            $this->responderErroValidacao($validate);
            return;
        }
        $this->responderSucesso($cupom);
    }

    /**
     * Código da entrada ("cupom" ou "codigo") normalizado; null se vazio.
     */
    public function lerCodigo($nome) {
        $codigo = ModelCupom::normalizarCodigo($this->getTexto($nome));
        if ($codigo === null || $codigo === "") {
            return null;
        }
        return $codigo;
    }

    /**
     * Cupom pelo código da entrada ("codigo"): null com o erro no Validate (formato ou inexistente) ou, sem erro, falha no banco.
     */
    private function lerCupom($validate) {
        $codigo = $this->lerCodigo("codigo");
        return $this->buscar($codigo, $validate);
    }

    /**
     * Cupom pelo código já normalizado: null com "Cupom não encontrado." no Validate (formato inválido ou inexistente) ou,
     * sem erro no Validate, falha no banco.
     */
    public function buscar($codigo, $validate) {
        if (!ModelCupom::isCodigoValido($codigo)) {
            $validate->addError(self::CAMPO, self::MENSAGEM_NAO_ENCONTRADO);
            return null;
        }
        $persistencia = new PersistenciaCupom();
        $cupom = $persistencia->getByCodigo($codigo);
        if ($cupom === null && !$persistencia->isErro()) {
            $validate->addError(self::CAMPO, self::MENSAGEM_NAO_ENCONTRADO);
        }
        return $cupom;
    }

    /**
     * Itens do carrinho de quem chamou (conta do cliente ou cookie), com variação e produto; [] sem carrinho, null se deu erro.
     */
    private function carregarItensCarrinho() {
        $dono = $this->getDonoCarrinho();
        if ($dono === null) {
            return [];
        }
        $persistencia = new PersistenciaCarrinho();
        return $persistencia->carregarRelacionamentos($persistencia->getByDono($dono));
    }

    /**
     * Confere as regras do cupom para a compra (centavos: bruto = preços normais, cobrado = com as promoções, a do produto e as automáticas) e calcula a
     * prévia nele: situação de hoje (inativo, agendado, vencido, esgotado pelos usos ativos), compra mínima (sobre o cobrado),
     * primeira compra e limite por cliente (com o cliente informado) e o maior desconto (D27). $travar conta os usos com
     * trava (o cupom já está travado, na transação do pedido). true, false com o motivo no Validate ("cupom") ou null se deu
     * erro no banco.
     */
    public function conferir($cupom, $idUsuario, $bruto, $cobrado, $travar, $validate) {
        $persistenciaResgate = new PersistenciaResgate();
        $usos = $persistenciaResgate->contarAtivos($cupom->getId(), null, $travar);
        if ($usos === null) {
            return null;
        }
        $situacao = $cupom->getSituacao(DateUtils::currentDate(), $usos);
        if ($situacao !== ModelCupom::SITUACAO_ATIVO) {
            $validate->addError(self::CAMPO, $this->getMensagemSituacao($cupom, $situacao));
            return false;
        }
        if ((int) $cobrado < $cupom->getMinimoCentavos()) {
            $validate->addError(self::CAMPO, "Este cupom vale para compras a partir de " . Dinheiro::paraReais($cupom->getMinimoCentavos()) . " (sem o frete).");
            return false;
        }
        if ($idUsuario !== null && $cupom->isPrimeiraCompra()) {
            $persistenciaPedido = new PersistenciaPedido();
            $compras = $persistenciaPedido->contarCompras($idUsuario, $travar);
            if ($compras === null) {
                return null;
            }
            if ($compras > 0) {
                $validate->addError(self::CAMPO, self::MENSAGEM_PRIMEIRA_COMPRA);
                return false;
            }
        }
        if ($idUsuario !== null && $cupom->getLimiteCliente() !== null) {
            $usosCliente = $persistenciaResgate->contarAtivos($cupom->getId(), $idUsuario, $travar);
            if ($usosCliente === null) {
                return null;
            }
            if ($usosCliente >= (int) $cupom->getLimiteCliente()) {
                $validate->addError(self::CAMPO, self::MENSAGEM_LIMITE_CLIENTE);
                return false;
            }
        }
        $cupom->calcularPrevia($bruto, $cobrado);
        if (!$cupom->isFreteGratis() && $cupom->getDescontoCentavos() < 1) {
            $validate->addError(self::CAMPO, self::MENSAGEM_PROMOCAO);
            return false;
        }
        return true;
    }

    /** Motivo de recusa conforme a situação do cupom (agendado, vencido, esgotado ou inativo). */
    /** Motivo de recusa conforme a situação do cupom (agendado, vencido, esgotado ou inativo). */
    private function getMensagemSituacao($cupom, $situacao) {
        if ($situacao === ModelCupom::SITUACAO_AGENDADO) {
            return "Este cupom vale a partir de " . $this->formatarData($cupom->getInicio()) . ".";
        }
        if ($situacao === ModelCupom::SITUACAO_VENCIDO) {
            return "Este cupom venceu em " . $this->formatarData($cupom->getFim()) . ".";
        }
        if ($situacao === ModelCupom::SITUACAO_ESGOTADO) {
            return self::MENSAGEM_ESGOTADO;
        }
        return self::MENSAGEM_INATIVO;
    }

    /** Converte AAAA-MM-DD em DD/MM/AAAA para as mensagens. */
    /** Converte AAAA-MM-DD em DD/MM/AAAA para as mensagens. */
    private function formatarData($data) {
        $partes = explode("-", (string) $data);
        if (count($partes) !== 3) {
            return (string) $data;
        }
        return $partes[2] . "/" . $partes[1] . "/" . $partes[0];
    }

    /**
     * GET (painel): paginado no servidor (pagina, por_pagina, busca no código, ordem, direcao), com os usos ativos e a situação.
     */
    public function listar() {
        $pagina = $this->lerPagina(PersistenciaCupom::ORDENS);
        if ($pagina === null) {
            return;
        }
        $persistencia = new PersistenciaCupom();
        $cupons = $persistencia->getPagina($pagina);
        if ($cupons === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderPagina($cupons, $pagina);
    }

    /**
     * GET (painel): ?id= do cupom + paginação (busca por nome, e-mail ou número do pedido): os usos com o pedido e o cliente.
     */
    public function resgates() {
        $id = $this->getQueryInteiro("id");
        if ($id === null || $id < 1) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
            return;
        }
        $pagina = $this->lerPagina(PersistenciaResgate::ORDENS);
        if ($pagina === null) {
            return;
        }
        $persistencia = new PersistenciaResgate();
        $resgates = $persistencia->getPaginaPorCupom($id, $pagina);
        if ($resgates === null) {
            $this->responderErroInterno();
            return;
        }
        $this->responderPagina($resgates, $pagina);
    }

    /**
     * POST (painel): id?, codigo, tipo (1 percentual, 2 valor fixo, 3 frete grátis), valor (% até 90 ou reais), minimo,
     * inicio e fim (AAAA-MM-DD, opcionais), limite_total e limite_cliente (opcionais), primeira_compra, acumula e ativo. Com id
     * altera o próprio cupom (404 se não existe; nunca cria). Auditado (cupom.salvar) na mesma transação.
     */
    public function salvar() {
        $id = $this->getInteiro("id");
        $persistencia = new PersistenciaCupom();
        $cupom = new ModelCupom();
        if ($id !== null) {
            $cupom = $persistencia->getById($id);
            if ($cupom === null && $persistencia->isErro()) {
                $this->responderErroInterno();
                return;
            }
            if ($cupom === null) {
                $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
                return;
            }
        }

        $validate = new Validate();
        $codigo = $this->lerCodigo("codigo");
        $tipo = $this->getInteiro("tipo");
        $valor = $this->lerCentavos("valor", $validate);
        $minimo = $this->lerCentavos("minimo", $validate);
        $inicio = $this->lerData("inicio", $validate);
        $fim = $this->lerData("fim", $validate);
        $limiteTotal = $this->lerLimite("limite_total", $validate);
        $limiteCliente = $this->lerLimite("limite_cliente", $validate);

        $validate->required("codigo", $codigo);
        if ($codigo !== null && !ModelCupom::isCodigoValido($codigo)) {
            $validate->addError("codigo", "Use de 3 a 30 letras, números ou hífen.");
        }
        if (!ModelCupom::isTipoValido($tipo)) {
            $validate->addError("tipo", "Escolha o tipo do cupom.");
        }
        if ($minimo === null) {
            $minimo = 0;
        }
        if ($tipo === ModelCupom::TIPO_FRETE) {
            $valor = 0;
        } else if ($tipo === ModelCupom::TIPO_PERCENTUAL && ($valor === null || $valor < 1 || $valor > ModelCupom::PERCENTUAL_MAXIMO)) {
            $validate->addError("valor", "Informe o percentual de 0,01 a 90.");
        } else if ($tipo === ModelCupom::TIPO_VALOR && ($valor === null || $valor < 1)) {
            $validate->addError("valor", "Informe o valor do desconto.");
        } else if ($tipo === ModelCupom::TIPO_VALOR && $minimo <= $valor) {
            $validate->addError("minimo", "A compra mínima precisa ser maior que o valor do desconto.");
        }
        if ($inicio !== null && $fim !== null && $fim < $inicio) {
            $validate->addError("fim", "O fim da validade não pode ser antes do início.");
        }
        if (!$validate->check()) {
            $this->responderErroValidacao($validate);
            return;
        }

        $outro = $persistencia->getByCodigo($codigo);
        if ($outro === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($outro !== null && (int) $outro->getId() !== (int) $id) {
            $validate->addError("codigo", self::MENSAGEM_CODIGO_REPETIDO);
            $this->responderErroValidacao($validate);
            return;
        }

        $antes = $cupom->getRecorteAuditoria();
        $cupom->setCodigo($codigo)->setTipo($tipo)->setValor(Dinheiro::paraTexto($valor))->setMinimo(Dinheiro::paraTexto($minimo));
        $cupom->setInicio($inicio)->setFim($fim)->setLimiteTotal($limiteTotal)->setLimiteCliente($limiteCliente);
        $cupom->setPrimeiraCompra($this->lerSimNao("primeira_compra"))->setAcumula($this->lerSimNao("acumula"))->setAtivo($this->lerSimNao("ativo"));

        $gravou = $this->emTransacao(function () use ($persistencia, $cupom, $id, $antes) {
            if ($id === null) {
                return $persistencia->insere($cupom) !== null
                    && $this->auditar(ModelAuditoria::CUPOM_SALVAR, ModelAuditoria::ENTIDADE_CUPOM, $cupom->getId(), null, $cupom->getRecorteAuditoria());
            }
            return $persistencia->altera($cupom)
                && $this->auditarAlteracao(ModelAuditoria::CUPOM_SALVAR, ModelAuditoria::ENTIDADE_CUPOM, $cupom->getId(), $antes, $cupom->getRecorteAuditoria());
        });
        if (!$gravou) {
            // Outra requisição gravou o mesmo código entre a conferência e a gravação (chave única).
            if ($persistencia->isDuplicidade()) {
                $validate->addError("codigo", self::MENSAGEM_CODIGO_REPETIDO);
                $this->responderErroValidacao($validate);
                return;
            }
            $this->responderErroInterno();
            return;
        }
        $relido = $this->reler($cupom->getId());
        if ($id === null) {
            $this->responderCriado($relido);
            return;
        }
        $this->responderSucesso($relido);
    }

    /**
     * Relê o cupom gravado com os usos (datas do banco); se a leitura falhar, devolve o gravado.
     */
    private function reler($id) {
        $persistencia = new PersistenciaCupom();
        $cupom = $persistencia->getById($id);
        $persistenciaResgate = new PersistenciaResgate();
        $usos = $persistenciaResgate->contarAtivos($id, null, false);
        if ($cupom === null || $usos === null) {
            $cupom = new ModelCupom();
            $cupom->setId($id);
            return $cupom;
        }
        return $cupom->setUsos($usos);
    }

    /**
     * POST (painel): id. Cupom já usado (resgate de qualquer situação) responde 409: o pedido aponta para ele; desative-o.
     */
    public function remover() {
        $id = $this->getInteiro("id");
        $persistencia = new PersistenciaCupom();
        $cupom = null;
        if ($id !== null) {
            $cupom = $persistencia->getById($id);
        }
        if ($cupom === null && $persistencia->isErro()) {
            $this->responderErroInterno();
            return;
        }
        if ($cupom === null) {
            $this->responderNaoEncontrado(self::MENSAGEM_NAO_ENCONTRADO);
            return;
        }
        $usado = false;
        $antes = $cupom->getRecorteAuditoria();
        $gravou = $this->emTransacao(function () use ($persistencia, $cupom, $antes, &$usado) {
            // A trava segura o cupom: um pedido com ele espera (ou já gravou o resgate e o 409 aparece).
            $persistenciaResgate = new PersistenciaResgate();
            if ($persistencia->bloquear($cupom->getId()) === null) {
                return false;
            }
            $usado = $persistenciaResgate->isCupomUsado($cupom->getId());
            if ($usado !== false) {
                return false;
            }
            return $persistencia->delete($cupom)
                && $this->auditar(ModelAuditoria::CUPOM_REMOVER, ModelAuditoria::ENTIDADE_CUPOM, $cupom->getId(), $antes, null);
        });
        if ($usado === true) {
            $this->responderErro(self::MENSAGEM_EM_USO, HttpStatus::CONFLICT);
            return;
        }
        if (!$gravou) {
            $this->responderErroInterno();
            return;
        }
        $this->responderSemConteudo();
    }

    /**
     * Valor em reais (ou % no percentual) em centavos inteiros (centésimos); null se vazio; inválido ou com mais de 2 casas
     * vai para o Validate.
     */
    private function lerCentavos($nome, $validate) {
        $valor = $this->getDecimal($nome);
        if ($valor === null) {
            return null;
        }
        $centavos = (int) round($valor * 100);
        if (abs($valor * 100 - $centavos) > 0.0001 || $centavos < 0 || $centavos > 99999999) {
            $validate->addError($nome, "Informe um valor válido, com até 2 casas.");
            return null;
        }
        return $centavos;
    }

    /** Lê uma data opcional AAAA-MM-DD; registra erro se inválida. */
    /** Lê uma data opcional AAAA-MM-DD; registra erro se inválida. */
    private function lerData($nome, $validate) {
        $data = $this->getTexto($nome);
        if ($data === null) {
            return null;
        }
        if (!DateUtils::isDataValida($data)) {
            $validate->addError($nome, "Informe a data no formato AAAA-MM-DD.");
            return null;
        }
        return $data;
    }

    /** Lê um limite opcional de 1 ao máximo; vazio significa sem limite. */
    /** Lê um limite opcional de 1 ao máximo; vazio significa sem limite. */
    private function lerLimite($nome, $validate) {
        $texto = $this->getTexto($nome);
        if ($texto === null) {
            return null;
        }
        $limite = $this->getInteiro($nome);
        if ($limite === null || $limite < 1 || $limite > ModelCupom::LIMITE_MAXIMO) {
            $validate->addError($nome, "Informe um número de 1 a " . ModelCupom::LIMITE_MAXIMO . " ou deixe em branco (sem limite).");
            return null;
        }
        return $limite;
    }

    /** Converte o campo sim/não em 1 ou 0 para a coluna. */
    /** Converte o campo sim/não em 1 ou 0 para a coluna. */
    private function lerSimNao($nome) {
        if ($this->getBooleano($nome) === true) {
            return 1;
        }
        return 0;
    }

}
