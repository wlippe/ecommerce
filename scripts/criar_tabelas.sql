-- Criação do schema e das tabelas. Rodar antes de dados_iniciais.sql.

CREATE SCHEMA IF NOT EXISTS luciloja DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE luciloja;

-- Opções gerenciadas no painel (Gerenciar tamanhos, modelagens e cores)

CREATE TABLE tamanho (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(6) NOT NULL,
    ordem INT NOT NULL DEFAULT 0,
    CONSTRAINT uq_tamanho_nome UNIQUE (nome)
) ENGINE=InnoDB;

CREATE TABLE modelagem (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(30) NOT NULL,
    guia TEXT NULL,
    CONSTRAINT uq_modelagem_nome UNIQUE (nome)
) ENGINE=InnoDB;

-- Categoria do produto (uma por produto, opcional): inativa (ativo = 0) some do filtro da loja e do cadastro novo

CREATE TABLE categoria (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(30) NOT NULL,
    ordem INT NOT NULL DEFAULT 0,
    ativo TINYINT NOT NULL DEFAULT 1,
    CONSTRAINT uq_categoria_nome UNIQUE (nome),
    CONSTRAINT ck_categoria_ativo CHECK (ativo IN (0, 1))
) ENGINE=InnoDB;

CREATE TABLE cor (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(30) NOT NULL,
    hex CHAR(7) NOT NULL,
    CONSTRAINT uq_cor_nome UNIQUE (nome)
) ENGINE=InnoDB;

-- Usuários (tipo: 0 admin, 1 cliente). verificado_em: quando o e-mail foi confirmado (NULL = não confirmado)
-- telefone: só dígitos com DDD; email_novo: e-mail pedido pela conta, que só vira o e-mail depois do clique no link enviado a ele.
-- Duas etapas do administrador (E17): totp_segredo é o segredo TOTP cifrado (sodium_crypto_secretbox com a CHAVE_TOTP do
-- config.php, base64 de nonce + cifra); totp_ativo_em, quando foi ativado (NULL = desativado); totp_passo, o último passo de
-- 30 s aceito (o mesmo código não vale duas vezes). As três ficam NULL juntas.
-- Papel do administrador (E47): 1 Dono (tudo), 2 Operador (só as áreas de ModelUsuario::PAPEIS); cliente fica NULL. ativo = 0: o
-- administrador desativado não entra e perde as sessões abertas; depois do cadastro só definirPapel e definirAtivo gravam.
-- excluido_em (E36): a conta foi excluída pelo titular e anonimizada (nome, e-mail e senha trocados); nunca mais entra nem aparece nas listas.

CREATE TABLE usuario (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    telefone VARCHAR(11) NULL,
    email_novo VARCHAR(150) NULL,
    senha VARCHAR(255) NOT NULL,
    tipo TINYINT NOT NULL DEFAULT 1,
    papel TINYINT NULL,
    ativo TINYINT NOT NULL DEFAULT 1,
    verificado_em DATETIME NULL,
    totp_segredo VARCHAR(255) NULL,
    totp_ativo_em DATETIME NULL,
    totp_passo BIGINT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    excluido_em DATETIME NULL,
    CONSTRAINT uq_usuario_email UNIQUE (email),
    CONSTRAINT ck_usuario_papel CHECK (papel IS NULL OR (papel IN (1, 2) AND tipo = 0)),
    CONSTRAINT ck_usuario_ativo CHECK (ativo IN (0, 1)),
    CONSTRAINT ck_usuario_telefone CHECK (telefone IS NULL OR telefone REGEXP '^[0-9]{10,11}$'),
    CONSTRAINT ck_usuario_totp CHECK ((totp_segredo IS NULL AND totp_ativo_em IS NULL) OR (totp_segredo IS NOT NULL AND totp_ativo_em IS NOT NULL))
) ENGINE=InnoDB;

-- Produto (status: 0 rascunho, 1 publicado, 2 arquivado: fora da loja, mas mantém pedidos e histórico). Peso em kg e
-- medidas em cm do produto embalado, usados na cotação do frete; o padrão é o de uma camiseta dobrada (0,300 kg, 2 x 20 x 30 cm)

CREATE TABLE produto (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    sku VARCHAR(30) NULL,
    id_modelagem INT NULL,
    id_categoria INT NULL,
    preco DECIMAL(10,2) NOT NULL,
    preco_promocional DECIMAL(10,2) NULL,
    custo DECIMAL(10,2) NULL,
    status TINYINT NOT NULL DEFAULT 1,
    descricao TEXT NULL,
    peso DECIMAL(6,3) NOT NULL DEFAULT 0.300,
    altura SMALLINT UNSIGNED NOT NULL DEFAULT 2,
    largura SMALLINT UNSIGNED NOT NULL DEFAULT 20,
    comprimento SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_produto_sku UNIQUE (sku),
    CONSTRAINT fk_produto_modelagem FOREIGN KEY (id_modelagem) REFERENCES modelagem(id),
    CONSTRAINT fk_produto_categoria FOREIGN KEY (id_categoria) REFERENCES categoria(id),
    CONSTRAINT ck_produto_preco CHECK (preco >= 0),
    CONSTRAINT ck_produto_preco_promocional CHECK (preco_promocional IS NULL OR preco_promocional >= 0),
    CONSTRAINT ck_produto_custo CHECK (custo IS NULL OR custo >= 0),
    CONSTRAINT ck_produto_peso CHECK (peso > 0 AND peso <= 30),
    CONSTRAINT ck_produto_medidas CHECK (altura BETWEEN 1 AND 100 AND largura BETWEEN 1 AND 100 AND comprimento BETWEEN 1 AND 100),
    CONSTRAINT ck_produto_status CHECK (status IN (0, 1, 2))
) ENGINE=InnoDB;

-- Imagens do produto (ordem 0 = capa; arquivo é o nome gerado no upload)

CREATE TABLE imagem (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_produto INT NOT NULL,
    arquivo VARCHAR(100) NOT NULL,
    ordem INT NOT NULL DEFAULT 0,
    CONSTRAINT fk_imagem_produto FOREIGN KEY (id_produto) REFERENCES produto(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Variações: estoque por produto x cor x tamanho

CREATE TABLE variacao (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_produto INT NOT NULL,
    id_cor INT NOT NULL,
    id_tamanho INT NOT NULL,
    quantidade INT UNSIGNED NOT NULL DEFAULT 0,
    CONSTRAINT uq_variacao UNIQUE (id_produto, id_cor, id_tamanho),
    CONSTRAINT fk_variacao_produto FOREIGN KEY (id_produto) REFERENCES produto(id) ON DELETE CASCADE,
    CONSTRAINT fk_variacao_cor FOREIGN KEY (id_cor) REFERENCES cor(id),
    CONSTRAINT fk_variacao_tamanho FOREIGN KEY (id_tamanho) REFERENCES tamanho(id)
) ENGINE=InnoDB;

-- Grade do produto: os tamanhos que ele tem (ex.: só P, M e G), independente do estoque.
-- O estoque só movimenta tamanhos da grade; tamanho em alguma grade não pode ser apagado.

CREATE TABLE grade (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_produto INT NOT NULL,
    id_tamanho INT NOT NULL,
    CONSTRAINT uq_grade UNIQUE (id_produto, id_tamanho),
    CONSTRAINT fk_grade_produto FOREIGN KEY (id_produto) REFERENCES produto(id) ON DELETE CASCADE,
    CONSTRAINT fk_grade_tamanho FOREIGN KEY (id_tamanho) REFERENCES tamanho(id)
) ENGINE=InnoDB;

-- Carrinho: uma linha por item. Visitante: chave é o hash SHA-256 do token do cookie LUCICARRINHO (o token só fica no
-- navegador) e id_usuario é NULL; cliente logado: id_usuario preenchido e chave NULL (o carrinho fica na conta).
-- Exatamente um dos dois existe (ck_carrinho_dono)

CREATE TABLE carrinho (
    id INT AUTO_INCREMENT PRIMARY KEY,
    chave CHAR(64) NULL,
    id_usuario INT NULL,
    id_variacao INT NOT NULL,
    quantidade INT UNSIGNED NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_carrinho UNIQUE (chave, id_variacao),
    CONSTRAINT uq_carrinho_usuario UNIQUE (id_usuario, id_variacao),
    CONSTRAINT fk_carrinho_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id) ON DELETE CASCADE,
    CONSTRAINT fk_carrinho_variacao FOREIGN KEY (id_variacao) REFERENCES variacao(id) ON DELETE CASCADE,
    CONSTRAINT ck_carrinho_dono CHECK ((chave IS NULL) <> (id_usuario IS NULL)),
    CONSTRAINT ck_carrinho_quantidade CHECK (quantidade >= 1)
) ENGINE=InnoDB;

-- Favoritos (E51; funcionalidade isolada): produtos que o cliente marcou com o coração; um por cliente e produto (UNIQUE:
-- favoritar de novo não duplica). Sai junto com o cliente ou o produto (CASCADE)

CREATE TABLE favorito (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
    id_produto INT NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_favorito UNIQUE (id_usuario, id_produto),
    CONSTRAINT fk_favorito_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id) ON DELETE CASCADE,
    CONSTRAINT fk_favorito_produto FOREIGN KEY (id_produto) REFERENCES produto(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Avisos de reposição, "Avise-me quando chegar" (E51; funcionalidade isolada): pedido do cliente para uma variação sem disponível.
-- situacao: 1 pendente, 2 enviado (o e-mail de reposição foi gravado em notificacao), 3 cancelado (pelo cliente ou pelo link do
-- e-mail). email é a fotografia do e-mail da conta no pedido do aviso. seletor + validador (hash SHA-256) são o token do link de
-- descadastro sem login, como a tabela token. O índice único da expressão deixa um só aviso pendente por cliente e variação
-- (enviado e cancelado ficam NULL e não contam), mesmo com pedidos em paralelo. Sai junto com o cliente ou a variação (CASCADE)

CREATE TABLE aviso (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_variacao INT NOT NULL,
    id_usuario INT NOT NULL,
    email VARCHAR(150) NOT NULL,
    seletor CHAR(24) NOT NULL,
    validador CHAR(64) NOT NULL,
    situacao TINYINT NOT NULL DEFAULT 1,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    enviado_em DATETIME NULL,
    CONSTRAINT uq_aviso_seletor UNIQUE (seletor),
    CONSTRAINT uq_aviso_pendente UNIQUE ((CASE WHEN situacao = 1 THEN CONCAT(id_usuario, '-', id_variacao) END)),
    CONSTRAINT fk_aviso_variacao FOREIGN KEY (id_variacao) REFERENCES variacao(id) ON DELETE CASCADE,
    CONSTRAINT fk_aviso_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id) ON DELETE CASCADE,
    CONSTRAINT ck_aviso_situacao CHECK (situacao IN (1, 2, 3)),
    INDEX ix_aviso_variacao (id_variacao, situacao, id)
) ENGINE=InnoDB;

-- Inscrições da newsletter (E55; funcionalidade isolada). email é único e normalizado em minúsculas; id_usuario liga ao cliente
-- quando o e-mail é de uma conta (NULL = visitante). origem: 1 rodapé, 2 conta, 3 checkout. situacao: 1 pendente (falta o clique
-- no e-mail), 2 confirmada, 3 descadastrada. consentido_em e ip guardam o consentimento mais recente. seletor + validador (hash
-- SHA-256) são o token do link do e-mail, como a tabela token: o validador é trocado a cada e-mail e depois de confirmar.
-- atualizado_em marca o último e-mail de confirmação (limite de um a cada 5 minutos e validade de 7 dias)

CREATE TABLE inscricao (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(150) NOT NULL,
    id_usuario INT NULL,
    origem TINYINT NOT NULL,
    situacao TINYINT NOT NULL DEFAULT 1,
    consentido_em DATETIME NOT NULL,
    ip VARCHAR(45) NOT NULL,
    seletor CHAR(24) NOT NULL,
    validador CHAR(64) NOT NULL,
    descadastro CHAR(64) NULL,
    confirmado_em DATETIME NULL,
    descadastrado_em DATETIME NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_inscricao_email UNIQUE (email),
    CONSTRAINT uq_inscricao_seletor UNIQUE (seletor),
    CONSTRAINT uq_inscricao_descadastro UNIQUE (descadastro),
    CONSTRAINT fk_inscricao_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id) ON DELETE SET NULL,
    CONSTRAINT ck_inscricao_origem CHECK (origem IN (1, 2, 3)),
    CONSTRAINT ck_inscricao_situacao CHECK (situacao IN (1, 2, 3))
) ENGINE=InnoDB;

-- Transportadoras (tipo: 1 Melhor Envio, cotação pela API; 2 manual, reservado para tabela própria; 3 retirada na loja).
-- prazo_extra são os dias de separação somados ao prazo da transportadora; cep é a origem da cotação (8 dígitos, NULL na
-- retirada); servicos são os ids dos serviços do Melhor Envio aceitos ("1,2" = PAC e SEDEX; NULL = todos); descricao é o
-- endereço e o horário da retirada. O índice único da expressão deixa uma só retirada (os outros tipos ficam NULL)

CREATE TABLE transportadora (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(60) NOT NULL,
    tipo TINYINT NOT NULL,
    ativo TINYINT NOT NULL DEFAULT 0,
    prazo_extra TINYINT UNSIGNED NOT NULL DEFAULT 0,
    cep CHAR(8) NULL,
    servicos VARCHAR(100) NULL,
    descricao VARCHAR(300) NULL,
    CONSTRAINT uq_transportadora_retirada UNIQUE ((CASE WHEN tipo = 3 THEN 3 END)),
    CONSTRAINT ck_transportadora_tipo CHECK (tipo IN (1, 2, 3)),
    CONSTRAINT ck_transportadora_ativo CHECK (ativo IN (0, 1)),
    CONSTRAINT ck_transportadora_prazo_extra CHECK (prazo_extra <= 30),
    CONSTRAINT ck_transportadora_cep CHECK (cep IS NULL OR cep REGEXP '^[0-9]{8}$')
) ENGINE=InnoDB;

-- Contas bancárias da loja (recebem o PIX manual). documento é o CPF ou o CNPJ do titular, só dígitos; tipo_chave da chave
-- PIX: 1 CPF, 2 CNPJ, 3 e-mail, 4 telefone (+55 com DDD), 5 aleatória (UUID). Segredos de gateways nunca ficam no banco

CREATE TABLE conta (
    id INT AUTO_INCREMENT PRIMARY KEY,
    titular VARCHAR(100) NOT NULL,
    documento VARCHAR(14) NOT NULL,
    banco VARCHAR(60) NOT NULL,
    agencia VARCHAR(10) NULL,
    numero VARCHAR(20) NULL,
    tipo_chave TINYINT NOT NULL,
    chave VARCHAR(77) NOT NULL,
    ativo TINYINT NOT NULL DEFAULT 1,
    CONSTRAINT ck_conta_documento CHECK (documento REGEXP '^([0-9]{11}|[0-9]{14})$'),
    CONSTRAINT ck_conta_tipo_chave CHECK (tipo_chave IN (1, 2, 3, 4, 5)),
    CONSTRAINT ck_conta_ativo CHECK (ativo IN (0, 1))
) ENGINE=InnoDB;

-- Meios de pagamento do checkout (tipo: 1 PIX com confirmação manual, 2 PIX automático pelo Mercado Pago, 3 cartão pelo
-- Card Payment Brick do Mercado Pago; reservado para depois: 4 boleto). nome e instrucoes aparecem para o cliente; o PIX manual
-- só fica ativo com uma conta (id_conta, que não pode ser excluída enquanto estiver em uso); o automático e o cartão não usam
-- conta (credenciais só no config.php)

CREATE TABLE recebimento (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tipo TINYINT NOT NULL,
    nome VARCHAR(40) NOT NULL,
    instrucoes VARCHAR(500) NULL,
    ordem TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ativo TINYINT NOT NULL DEFAULT 0,
    id_conta INT NULL,
    -- expiracao: minutos para pagar (e da reserva); desconto: % sobre o subtotal cobrado (antes do frete); parcelas (máximo) e
    -- parcela_minima (valor mínimo de cada parcela) valem só para o cartão (E25).
    expiracao SMALLINT UNSIGNED NOT NULL DEFAULT 120,
    desconto DECIMAL(5,2) NOT NULL DEFAULT 0,
    parcelas TINYINT UNSIGNED NOT NULL DEFAULT 1,
    parcela_minima DECIMAL(10,2) NOT NULL DEFAULT 0,
    CONSTRAINT fk_recebimento_conta FOREIGN KEY (id_conta) REFERENCES conta(id),
    CONSTRAINT ck_recebimento_tipo CHECK (tipo IN (1, 2, 3)),
    CONSTRAINT ck_recebimento_ativo CHECK (ativo IN (0, 1)),
    CONSTRAINT ck_recebimento_ordem CHECK (ordem <= 99),
    CONSTRAINT ck_recebimento_expiracao CHECK (expiracao BETWEEN 30 AND 4320),
    CONSTRAINT ck_recebimento_desconto CHECK (desconto BETWEEN 0 AND 50),
    CONSTRAINT ck_recebimento_parcelas CHECK (parcelas BETWEEN 1 AND 12),
    CONSTRAINT ck_recebimento_parcela_minima CHECK (parcela_minima >= 0),
    CONSTRAINT ck_recebimento_pix CHECK (tipo <> 1 OR ativo = 0 OR id_conta IS NOT NULL)
) ENGINE=InnoDB;

-- Pedidos (situacao: 1 aguardando pagamento, 2 pago, 3 cancelado, 4 expirado, 5 revisão, 6 concluído; pagamento_situacao:
-- 1 pendente, 2 aprovado, 3 estorno pendente, 4 estornado; envio_situacao: NULL antes do pagamento, 1 aguardando, 2 separando,
-- 3 postado, 4 entregue, 5 devolução; as três só mudam por UPDATE condicional (E13). pagamento: o tipo do
-- meio escolhido, o mesmo de recebimento.tipo). Fotografia da compra: comprador, endereço, frete, pagamento e valores são
-- copiados aqui e nunca relidos do cadastro (recebimento, instrucoes e pix_* guardam o meio e a conta PIX daquele momento;
-- local_retirada, o endereço e o horário da retirada). chave é a idempotência (UUID gerado pela tela a cada tentativa),
-- única por cliente. Na retirada o endereço fica NULL.
-- subtotal_bruto soma os preços normais; desconto é a economia das promoções; total = subtotal_bruto - desconto - promocao_desconto - cupom_desconto - desconto_pagamento + frete (desconto_pagamento: o % do meio de pagamento na compra, sobre o subtotal já com a promoção automática e o cupom).
-- Promoção automática (E53, fotografia): promocao_desconto é o desconto das promoções automáticas nos produtos (além do preço promocional do produto), promocao_nome os nomes aplicados (NULL sem promoção) e promocao_frete = 1 quando uma promoção de frete grátis zerou o frete.
-- Cupom (E52, fotografia): cupom é o código usado (NULL sem cupom), cupom_desconto o desconto dele nos produtos e cupom_frete = 1 quando o
-- cupom de frete grátis zerou o frete; o uso fica na tabela resgate.
-- termos_versao e privacidade_versao: versões das páginas aceitas na compra (NULL nos pedidos anteriores ao aceite e quando a página estava desativada)
-- rastreio, nota_numero/nota_chave (NF-e de 44 dígitos) e as datas pago_em, postado_em, entregue_em e cancelado_em são do painel
-- id_original (E45): o pedido de troca aponta para o pedido original (UNIQUE: um pedido de troca por pedido); NULL nos demais

CREATE TABLE pedido (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
    id_original INT NULL,
    situacao TINYINT NOT NULL DEFAULT 1,
    pagamento_situacao TINYINT NOT NULL DEFAULT 1,
    envio_situacao TINYINT NULL,
    pagamento TINYINT NOT NULL DEFAULT 1,
    id_recebimento INT NULL,
    recebimento VARCHAR(40) NOT NULL,
    instrucoes VARCHAR(500) NULL,
    pix_titular VARCHAR(100) NULL,
    pix_tipo TINYINT NULL,
    pix_chave VARCHAR(77) NULL,
    pix_banco VARCHAR(60) NULL,
    chave CHAR(36) NOT NULL,
    nome VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    telefone VARCHAR(11) NOT NULL,
    cpf CHAR(11) NOT NULL,
    cep CHAR(8) NULL,
    logradouro VARCHAR(150) NULL,
    numero VARCHAR(20) NULL,
    complemento VARCHAR(100) NULL,
    bairro VARCHAR(100) NULL,
    cidade VARCHAR(100) NULL,
    uf CHAR(2) NULL,
    id_transportadora INT NULL,
    transportadora VARCHAR(60) NOT NULL,
    servico VARCHAR(60) NOT NULL,
    prazo SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    retirada TINYINT NOT NULL DEFAULT 0,
    local_retirada VARCHAR(300) NULL,
    subtotal_bruto DECIMAL(10,2) NOT NULL,
    desconto DECIMAL(10,2) NOT NULL DEFAULT 0,
    desconto_pagamento DECIMAL(10,2) NOT NULL DEFAULT 0,
    cupom VARCHAR(30) NULL,
    cupom_desconto DECIMAL(10,2) NOT NULL DEFAULT 0,
    cupom_frete TINYINT NOT NULL DEFAULT 0,
    promocao_desconto DECIMAL(10,2) NOT NULL DEFAULT 0,
    promocao_nome VARCHAR(150) NULL,
    promocao_frete TINYINT NOT NULL DEFAULT 0,
    frete DECIMAL(10,2) NOT NULL DEFAULT 0,
    total DECIMAL(10,2) NOT NULL,
    expira_em DATETIME NOT NULL,
    rastreio VARCHAR(40) NULL,
    nota_numero VARCHAR(9) NULL,
    nota_chave CHAR(44) NULL,
    pago_em DATETIME NULL,
    postado_em DATETIME NULL,
    entregue_em DATETIME NULL,
    cancelado_em DATETIME NULL,
    termos_versao INT NULL,
    privacidade_versao INT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_pedido_chave UNIQUE (id_usuario, chave),
    CONSTRAINT uq_pedido_original UNIQUE (id_original),
    CONSTRAINT fk_pedido_original FOREIGN KEY (id_original) REFERENCES pedido(id),
    CONSTRAINT fk_pedido_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id),
    CONSTRAINT fk_pedido_transportadora FOREIGN KEY (id_transportadora) REFERENCES transportadora(id) ON DELETE SET NULL,
    CONSTRAINT fk_pedido_recebimento FOREIGN KEY (id_recebimento) REFERENCES recebimento(id) ON DELETE SET NULL,
    CONSTRAINT ck_pedido_situacao CHECK (situacao IN (1, 2, 3, 4, 5, 6)),
    CONSTRAINT ck_pedido_pagamento_situacao CHECK (pagamento_situacao IN (1, 2, 3, 4)),
    CONSTRAINT ck_pedido_envio_situacao CHECK (envio_situacao IS NULL OR envio_situacao IN (1, 2, 3, 4, 5)),
    CONSTRAINT ck_pedido_envio_pago CHECK (envio_situacao IS NULL OR pagamento_situacao <> 1),
    CONSTRAINT ck_pedido_nota_numero CHECK (nota_numero IS NULL OR nota_numero REGEXP '^[0-9]{1,9}$'),
    CONSTRAINT ck_pedido_nota_chave CHECK (nota_chave IS NULL OR nota_chave REGEXP '^[0-9]{44}$'),
    CONSTRAINT ck_pedido_pagamento CHECK (pagamento IN (1, 2, 3)),
    CONSTRAINT ck_pedido_pix_tipo CHECK (pix_tipo IS NULL OR pix_tipo IN (1, 2, 3, 4, 5)),
    CONSTRAINT ck_pedido_pix CHECK (pagamento <> 1 OR (pix_titular IS NOT NULL AND pix_tipo IS NOT NULL AND pix_chave IS NOT NULL)),
    CONSTRAINT ck_pedido_retirada CHECK (retirada IN (0, 1)),
    CONSTRAINT ck_pedido_aceite CHECK ((termos_versao IS NULL OR termos_versao >= 1) AND (privacidade_versao IS NULL OR privacidade_versao >= 1)),
    CONSTRAINT ck_pedido_cpf CHECK (cpf REGEXP '^[0-9]{11}$'),
    CONSTRAINT ck_pedido_telefone CHECK (telefone REGEXP '^[0-9]{10,11}$'),
    CONSTRAINT ck_pedido_cep CHECK (cep IS NULL OR cep REGEXP '^[0-9]{8}$'),
    CONSTRAINT ck_pedido_endereco CHECK (retirada = 1 OR (cep IS NOT NULL AND logradouro IS NOT NULL AND numero IS NOT NULL
        AND bairro IS NOT NULL AND cidade IS NOT NULL AND uf IS NOT NULL)),
    CONSTRAINT ck_pedido_valores CHECK (subtotal_bruto >= 0 AND desconto >= 0 AND desconto_pagamento >= 0 AND frete >= 0 AND total >= 0),
    CONSTRAINT ck_pedido_cupom CHECK (cupom_desconto >= 0 AND cupom_frete IN (0, 1) AND (cupom IS NOT NULL OR (cupom_desconto = 0 AND cupom_frete = 0))),
    CONSTRAINT ck_pedido_promocao CHECK (promocao_desconto >= 0 AND promocao_frete IN (0, 1) AND (promocao_nome IS NOT NULL OR (promocao_desconto = 0 AND promocao_frete = 0))),
    INDEX ix_pedido_situacao (situacao, criado_em),
    INDEX ix_pedido_expira (situacao, expira_em),
    INDEX ix_pedido_usuario (id_usuario, criado_em)
) ENGINE=InnoDB;

-- Itens do pedido: fotografia do produto, da cor, do tamanho e dos preços na hora da compra (capa é o nome do arquivo).
-- desconto_promocao (E53): o desconto das promoções automáticas nesta linha (o subtotal continua sendo preço x quantidade).
-- O painel não exclui produto nem variação vendidos (409); se um dia sair, o item fica com os ids NULL e a fotografia continua

CREATE TABLE item (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_pedido INT NOT NULL,
    id_variacao INT NULL,
    id_produto INT NULL,
    produto VARCHAR(100) NOT NULL,
    sku VARCHAR(30) NULL,
    cor VARCHAR(30) NOT NULL,
    hex CHAR(7) NOT NULL,
    tamanho VARCHAR(6) NOT NULL,
    capa VARCHAR(100) NULL,
    preco DECIMAL(10,2) NOT NULL,
    preco_normal DECIMAL(10,2) NOT NULL,
    custo DECIMAL(10,2) NULL,
    quantidade INT UNSIGNED NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    desconto_promocao DECIMAL(10,2) NOT NULL DEFAULT 0,
    CONSTRAINT fk_item_pedido FOREIGN KEY (id_pedido) REFERENCES pedido(id) ON DELETE CASCADE,
    CONSTRAINT fk_item_variacao FOREIGN KEY (id_variacao) REFERENCES variacao(id) ON DELETE SET NULL,
    CONSTRAINT fk_item_produto FOREIGN KEY (id_produto) REFERENCES produto(id) ON DELETE SET NULL,
    CONSTRAINT ck_item_quantidade CHECK (quantidade >= 1),
    CONSTRAINT ck_item_custo CHECK (custo IS NULL OR custo >= 0),
    CONSTRAINT ck_item_valores CHECK (preco >= 0 AND preco_normal >= 0 AND subtotal >= 0 AND desconto_promocao >= 0 AND desconto_promocao <= subtotal)
) ENGINE=InnoDB;

-- Reservas de estoque dos pedidos aguardando pagamento (2 h no PIX manual, 30 min no automático: o expira_em do pedido). Disponível = variacao.quantidade menos as reservas com
-- expira_em > NOW() de pedidos ainda em situacao 1; vencida ou de pedido que saiu do aguardando, deixa de contar sozinha.
-- Variação com reserva (de qualquer situação) não pode ser apagada (RESTRICT): o pedido continua ligado a ela

CREATE TABLE reserva (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_pedido INT NOT NULL,
    id_variacao INT NOT NULL,
    quantidade INT UNSIGNED NOT NULL,
    expira_em DATETIME NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_reserva UNIQUE (id_pedido, id_variacao),
    CONSTRAINT fk_reserva_pedido FOREIGN KEY (id_pedido) REFERENCES pedido(id) ON DELETE CASCADE,
    CONSTRAINT fk_reserva_variacao FOREIGN KEY (id_variacao) REFERENCES variacao(id),
    CONSTRAINT ck_reserva_quantidade CHECK (quantidade >= 1),
    INDEX ix_reserva_variacao (id_variacao, expira_em)
) ENGINE=InnoDB;

-- Cupons de desconto (E52; funcionalidade isolada). codigo em maiúsculas (A-Z, 0-9 e hífen), único. tipo: 1 percentual (valor = %,
-- até 90), 2 valor fixo em reais (exige compra mínima maior que o valor), 3 frete grátis (valor 0). minimo: compra mínima (produtos
-- com as promoções, sem frete). inicio e fim: validade em datas inclusivas (NULL = sem limite). limite_total e limite_cliente: usos
-- (resgates ativos; NULL = sem limite). acumula = 1 soma o cupom à promoção (sobre o preço promocional); 0 vale o maior desconto (D27).
CREATE TABLE cupom (
    id INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(30) NOT NULL,
    tipo TINYINT NOT NULL,
    valor DECIMAL(10,2) NOT NULL DEFAULT 0,
    minimo DECIMAL(10,2) NOT NULL DEFAULT 0,
    inicio DATE NULL,
    fim DATE NULL,
    limite_total INT NULL,
    limite_cliente INT NULL,
    primeira_compra TINYINT NOT NULL DEFAULT 0,
    acumula TINYINT NOT NULL DEFAULT 0,
    ativo TINYINT NOT NULL DEFAULT 1,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_cupom_codigo UNIQUE (codigo),
    CONSTRAINT ck_cupom_codigo CHECK (REGEXP_LIKE(codigo, '^[A-Z0-9-]{3,30}$', 'c')),
    CONSTRAINT ck_cupom_tipo CHECK (tipo IN (1, 2, 3)),
    CONSTRAINT ck_cupom_valor CHECK ((tipo = 1 AND valor > 0 AND valor <= 90) OR (tipo = 2 AND valor > 0 AND minimo > valor) OR (tipo = 3 AND valor = 0)),
    CONSTRAINT ck_cupom_minimo CHECK (minimo >= 0),
    CONSTRAINT ck_cupom_validade CHECK (inicio IS NULL OR fim IS NULL OR fim >= inicio),
    CONSTRAINT ck_cupom_limites CHECK ((limite_total IS NULL OR limite_total >= 1) AND (limite_cliente IS NULL OR limite_cliente >= 1)),
    CONSTRAINT ck_cupom_opcoes CHECK (primeira_compra IN (0, 1) AND acumula IN (0, 1) AND ativo IN (0, 1))
) ENGINE=InnoDB;

-- Usos dos cupons (E52): um por pedido, gravado na transação do pedido com o cupom travado (FOR UPDATE). desconto é o benefício
-- na compra (o desconto nos produtos ou, no frete grátis, o frete dispensado). situacao: 1 ativo (conta no limite), 2 liberado
-- (pedido cancelado ou expirado antes do pagamento; o pagamento depois da expiração volta a 1). Cupom com resgate não se apaga.
CREATE TABLE resgate (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_cupom INT NOT NULL,
    id_pedido INT NOT NULL,
    id_usuario INT NOT NULL,
    desconto DECIMAL(10,2) NOT NULL DEFAULT 0,
    situacao TINYINT NOT NULL DEFAULT 1,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_resgate_pedido UNIQUE (id_pedido),
    CONSTRAINT fk_resgate_cupom FOREIGN KEY (id_cupom) REFERENCES cupom(id),
    CONSTRAINT fk_resgate_pedido FOREIGN KEY (id_pedido) REFERENCES pedido(id),
    CONSTRAINT fk_resgate_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id),
    CONSTRAINT ck_resgate_situacao CHECK (situacao IN (1, 2)),
    CONSTRAINT ck_resgate_desconto CHECK (desconto >= 0),
    INDEX ix_resgate_cupom (id_cupom, situacao, id_usuario)
) ENGINE=InnoDB;

-- Promoções automáticas (E53; funcionalidade isolada). tipo: 1 leve N pague M (compre/pague; as unidades mais baratas saem grátis; id_categoria
-- NULL = todos os produtos), 2 percentual numa categoria (percentual, id_categoria), 3 frete grátis acima de minimo (zera as opções de
-- transportadora), 4 combo (percentual em todas as unidades das categorias id_categoria e id_combo quando o carrinho tem as duas). percentual em
-- pontos (0,01 a 90). inicio e fim: validade em datas inclusivas (NULL = sem limite). ordem: menor vale primeiro no empate. O pedido guarda a
-- fotografia (nome e valor), sem chave estrangeira: a promoção pode ser excluída. A categoria em uso não se apaga (RESTRICT).
CREATE TABLE promocao (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(60) NOT NULL,
    tipo TINYINT NOT NULL,
    id_categoria INT NULL,
    id_combo INT NULL,
    compre TINYINT UNSIGNED NULL,
    pague TINYINT UNSIGNED NULL,
    percentual DECIMAL(5,2) NULL,
    minimo DECIMAL(10,2) NOT NULL DEFAULT 0,
    inicio DATE NULL,
    fim DATE NULL,
    ativo TINYINT NOT NULL DEFAULT 1,
    ordem INT NOT NULL DEFAULT 0,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_promocao_categoria FOREIGN KEY (id_categoria) REFERENCES categoria(id),
    CONSTRAINT fk_promocao_combo FOREIGN KEY (id_combo) REFERENCES categoria(id),
    CONSTRAINT ck_promocao_tipo CHECK (tipo IN (1, 2, 3, 4)),
    CONSTRAINT ck_promocao_leve CHECK (tipo <> 1 OR (compre IS NOT NULL AND pague IS NOT NULL AND compre BETWEEN 2 AND 10 AND pague >= 1 AND pague < compre)),
    CONSTRAINT ck_promocao_percentual CHECK (tipo NOT IN (2, 4) OR (percentual IS NOT NULL AND percentual > 0 AND percentual <= 90 AND id_categoria IS NOT NULL)),
    CONSTRAINT ck_promocao_frete CHECK (tipo <> 3 OR minimo > 0),
    CONSTRAINT ck_promocao_combo CHECK (tipo <> 4 OR (id_combo IS NOT NULL AND id_combo <> id_categoria)),
    CONSTRAINT ck_promocao_minimo CHECK (minimo >= 0),
    CONSTRAINT ck_promocao_validade CHECK (inicio IS NULL OR fim IS NULL OR fim >= inicio),
    CONSTRAINT ck_promocao_ativo CHECK (ativo IN (0, 1)),
    INDEX ix_promocao_ativo (ativo, ordem)
) ENGINE=InnoDB;

-- Cobranças do PIX automático e do cartão no provedor (provedor: 1 Mercado Pago). Uma por pedido do PIX automático, gravada na mesma
-- transação do pedido (situacao 1) com a chave de idempotência (UUID) enviada ao provedor; a chamada ao provedor é feita
-- depois do commit. situacao: 1 criando, 2 aguardando o pagamento (com o copia e cola), 3 aprovado, 4 recusado/cancelado,
-- 5 expirado, 6 falha ao criar ("Gerar PIX novamente" reusa a mesma linha e a mesma idempotência). externo é o id da order no
-- provedor (único por provedor). Muda só por UPDATE condicional pela situação lida. consultado_em é a última consulta ao
-- provedor (conciliação sem tarefa agendada: no máximo uma a cada 30 s pela tela do cliente). RESTRICT: o pedido não se apaga

CREATE TABLE pagamento (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_pedido INT NOT NULL,
    provedor TINYINT NOT NULL,
    externo VARCHAR(64) NULL,
    idempotencia CHAR(36) NOT NULL,
    situacao TINYINT NOT NULL DEFAULT 1,
    valor DECIMAL(10,2) NOT NULL,
    copia_cola TEXT NULL,
    -- Cartão (E25; preenchidas = cobrança de cartão, NULL no PIX): bandeira (payment_method_id do Brick, ex.: "visa"), parcelas,
    -- final_cartao (só os 4 últimos dígitos) e motivo (status_detail da recusa, ex.: "insufficient_amount"). Nunca número,
    -- validade, CVV, token nem documento do pagador (PCI). Cada tentativa de cartão é uma linha nova (nunca duas ativas).
    bandeira VARCHAR(20) NULL,
    parcelas TINYINT UNSIGNED NULL,
    final_cartao CHAR(4) NULL,
    motivo VARCHAR(40) NULL,
    expira_em DATETIME NOT NULL,
    consultado_em DATETIME NULL,
    -- Estorno pelo Mercado Pago (E26), só em cobrança aprovada: estorno_situacao NULL = nenhum, 1 solicitando (gravado antes da
    -- chamada), 2 solicitado (o provedor aceitou; aguarda a confirmação), 3 estornado (confirmado pelo webhook ou pela consulta),
    -- 4 falha (a chamada falhou; "Tentar estorno novamente" usa a mesma idempotência), 5 parcial (visto no provedor; E45).
    estorno_situacao TINYINT NULL,
    estorno_solicitado_em DATETIME NULL,
    estornado_em DATETIME NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_pagamento_idempotencia UNIQUE (idempotencia),
    CONSTRAINT uq_pagamento_externo UNIQUE (provedor, externo),
    CONSTRAINT fk_pagamento_pedido FOREIGN KEY (id_pedido) REFERENCES pedido(id),
    CONSTRAINT ck_pagamento_provedor CHECK (provedor IN (1)),
    CONSTRAINT ck_pagamento_situacao CHECK (situacao IN (1, 2, 3, 4, 5, 6)),
    CONSTRAINT ck_pagamento_valor CHECK (valor >= 0),
    CONSTRAINT ck_pagamento_parcelas CHECK (parcelas IS NULL OR parcelas BETWEEN 1 AND 12),
    CONSTRAINT ck_pagamento_final CHECK (final_cartao IS NULL OR final_cartao REGEXP '^[0-9]{4}$'),
    CONSTRAINT ck_pagamento_bandeira CHECK (bandeira IS NULL OR bandeira REGEXP '^[a-z0-9_]{1,20}$'),
    CONSTRAINT ck_pagamento_estorno CHECK (estorno_situacao IS NULL OR (estorno_situacao IN (1, 2, 3, 4, 5) AND situacao = 3)),
    CONSTRAINT ck_pagamento_estornado CHECK (estornado_em IS NULL OR estorno_situacao = 3),
    INDEX ix_pagamento_pedido (id_pedido)
) ENGINE=InnoDB;

-- Notificações (webhooks) recebidas dos provedores (provedor: 1 Mercado Pago, 2 Melhor Envio (E29, rastreio das etiquetas)), só depois de a assinatura conferir.
-- externo é o id da notificação (o x-request-id), único por provedor: a repetida não é reprocessada depois de processada ou
-- ignorada. tipo é a ação ("order.processed"), recurso o id da order no provedor e id_pagamento a nossa cobrança, quando
-- achada. situacao: 0 recebido (em processamento), 1 processado, 2 ignorado (irrelevante ou de cobrança desconhecida),
-- 3 erro (a próxima entrega reprocessa). Nada do corpo nem dado pessoal é guardado. RESTRICT: a cobrança não se apaga

CREATE TABLE evento (
    id INT AUTO_INCREMENT PRIMARY KEY,
    provedor TINYINT NOT NULL,
    externo VARCHAR(100) NOT NULL,
    tipo VARCHAR(60) NULL,
    recurso VARCHAR(64) NULL,
    id_pagamento INT NULL,
    situacao TINYINT NOT NULL DEFAULT 0,
    tentativas SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    processado_em DATETIME NULL,
    CONSTRAINT uq_evento_externo UNIQUE (provedor, externo),
    CONSTRAINT fk_evento_pagamento FOREIGN KEY (id_pagamento) REFERENCES pagamento(id),
    CONSTRAINT ck_evento_provedor CHECK (provedor IN (1, 2)),
    CONSTRAINT ck_evento_situacao CHECK (situacao IN (0, 1, 2, 3)),
    INDEX ix_evento_situacao (situacao, criado_em)
) ENGINE=InnoDB;

-- Etiquetas do Melhor Envio (E29), uma ativa por pedido (o índice único da expressão ignora as canceladas). externo é o id da
-- etiqueta no Melhor Envio (UUID), protocolo o ORD-..., servico o id do serviço (1 PAC, 2 SEDEX...), transportadora o nome e o
-- serviço gravados no pedido e custo o valor pago com o saldo da carteira. situacao: 1 gerando (gravada, ainda não está no
-- carrinho), 2 no carrinho, 3 paga, 4 gerada, 5 impressa, 6 postada, 7 entregue, 8 cancelada, 9 falha; passo é o último passo
-- concluído do fluxo carrinho → compra → geração (1 a 4), por onde a falha e o "Tentar novamente" retomam sem comprar duas vezes.
-- etiqueta é a URL de impressão (o PDF nunca é guardado); consultado_em limita as consultas de rastreio. Muda só por UPDATE
-- condicional (PersistenciaEntrega); RESTRICT: pedido e usuário não se apagam

CREATE TABLE entrega (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_pedido INT NOT NULL,
    id_usuario INT NULL,
    externo VARCHAR(64) NULL,
    protocolo VARCHAR(40) NULL,
    servico INT NOT NULL,
    transportadora VARCHAR(100) NULL,
    custo DECIMAL(10,2) NULL,
    situacao TINYINT NOT NULL DEFAULT 1,
    passo TINYINT NOT NULL DEFAULT 1,
    rastreio VARCHAR(40) NULL,
    etiqueta VARCHAR(255) NULL,
    consultado_em DATETIME NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_entrega_externo UNIQUE (externo),
    CONSTRAINT uq_entrega_ativa UNIQUE ((CASE WHEN situacao <> 8 THEN id_pedido END)),
    CONSTRAINT fk_entrega_pedido FOREIGN KEY (id_pedido) REFERENCES pedido(id),
    CONSTRAINT fk_entrega_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id),
    CONSTRAINT ck_entrega_situacao CHECK (situacao BETWEEN 1 AND 9),
    CONSTRAINT ck_entrega_passo CHECK (passo BETWEEN 1 AND 4),
    CONSTRAINT ck_entrega_externo CHECK (passo = 1 OR externo IS NOT NULL),
    CONSTRAINT ck_entrega_servico CHECK (servico > 0),
    CONSTRAINT ck_entrega_custo CHECK (custo IS NULL OR custo >= 0),
    INDEX ix_entrega_pedido (id_pedido, criado_em)
) ENGINE=InnoDB;

-- Eventos de rastreio de uma etiqueta (E29), vindos do webhook do Melhor Envio ou da consulta: situacao é o código do Melhor
-- Envio (posted, delivered...), descricao o texto exibido, localidade (quando houver) e ocorrido_em a data do evento. O
-- índice único não deixa o mesmo evento entrar duas vezes. Nada de dado pessoal do destinatário

CREATE TABLE rastreio (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_entrega INT NOT NULL,
    situacao VARCHAR(20) NOT NULL,
    descricao VARCHAR(150) NOT NULL,
    localidade VARCHAR(100) NULL,
    ocorrido_em DATETIME NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_rastreio_evento UNIQUE (id_entrega, situacao, ocorrido_em),
    CONSTRAINT fk_rastreio_entrega FOREIGN KEY (id_entrega) REFERENCES entrega(id),
    CONSTRAINT ck_rastreio_situacao CHECK (situacao REGEXP '^[a-z_]{1,20}$')
) ENGINE=InnoDB;

-- Estoque: movimentações das variações (tipo: 1 entrada, 2 saída, 3 ajuste de inventário). id_usuario NULL = movimentação
-- automática do sistema; id_pedido liga a baixa ao pedido (RESTRICT: pedido não se apaga e o histórico sobrevive).
-- Fica depois de pedido por causa da chave estrangeira

CREATE TABLE estoque (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_variacao INT NOT NULL,
    id_usuario INT NULL,
    id_pedido INT NULL,
    tipo TINYINT NOT NULL,
    quantidade INT NOT NULL,
    saldo_resultante INT NOT NULL,
    referencia VARCHAR(100) NULL,
    observacoes TEXT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_estoque_variacao FOREIGN KEY (id_variacao) REFERENCES variacao(id) ON DELETE CASCADE,
    CONSTRAINT fk_estoque_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id),
    INDEX ix_estoque_pedido (id_pedido),
    CONSTRAINT fk_estoque_pedido FOREIGN KEY (id_pedido) REFERENCES pedido(id),
    CONSTRAINT ck_estoque_tipo CHECK (tipo IN (1, 2, 3))
) ENGINE=InnoDB;

-- Linha do tempo do pedido (a mesma fotografia que o pedido: nada é relido do cadastro). situacao é a do pedido depois do
-- evento (1 aguardando, 2 pago, 3 cancelado, 4 expirado, 5 revisão, 6 concluído); id_usuario NULL = o Sistema; descricao é um texto
-- curto, sem dados pessoais. Gravada na mesma transação da mudança; nunca se apaga nem se altera (RESTRICT: pedido e
-- usuário com histórico não se apagam)

CREATE TABLE historico (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_pedido INT NOT NULL,
    id_usuario INT NULL,
    situacao TINYINT NOT NULL,
    descricao VARCHAR(150) NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_historico_pedido FOREIGN KEY (id_pedido) REFERENCES pedido(id),
    CONSTRAINT fk_historico_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id),
    CONSTRAINT ck_historico_situacao CHECK (situacao IN (1, 2, 3, 4, 5, 6)),
    INDEX ix_historico_pedido (id_pedido, criado_em)
) ENGINE=InnoDB;

-- Campanhas de e-mail (E56): mensagem em texto puro para um segmento (1 inscritos, 2 inativos: já compraram e não compram há 90 dias, 3 recorrentes:
-- 2 ou mais pedidos pagos); sempre só para e-mails com a inscrição da newsletter CONFIRMADA (consentimento). situacao: 1 rascunho, 2 enviando,
-- 3 concluída, 4 cancelada; muda só por UPDATE condicional. destinatarios = quantos e-mails já foram registrados em notificacao (id_campanha),
-- que o envio em lotes pela fila das tarefas preenche. Fica antes de notificacao (que aponta para ela).
CREATE TABLE campanha (
    id INT AUTO_INCREMENT PRIMARY KEY,
    assunto VARCHAR(150) NOT NULL,
    mensagem TEXT NOT NULL,
    segmento TINYINT NOT NULL DEFAULT 1,
    situacao TINYINT NOT NULL DEFAULT 1,
    id_usuario INT NOT NULL,
    destinatarios INT NOT NULL DEFAULT 0,
    iniciada_em DATETIME NULL,
    concluida_em DATETIME NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_campanha_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id),
    CONSTRAINT ck_campanha_segmento CHECK (segmento IN (1, 2, 3)),
    CONSTRAINT ck_campanha_situacao CHECK (situacao IN (1, 2, 3, 4)),
    CONSTRAINT ck_campanha_destinatarios CHECK (destinatarios >= 0),
    INDEX ix_campanha_situacao (situacao, iniciada_em)
) ENGINE=InnoDB;

-- Notificações por e-mail dos pedidos (evento: 1 recebido, 2 pago, 3 enviado, 4 cancelado, 5 arrependimento (recibo e recusa da devolução), 6 estornado (E26), 7 reposição de estoque (E51, sem pedido), 8 carrinho abandonado (E56), 9 campanha (E56, id_campanha; UNIQUE por campanha e e-mail), 10 atendimento (E58, confirmação do chamado; id_pedido do chamado ou NULL); situacao: 0 pendente, 1 enviado,
-- 2 falha). A linha é gravada na mesma transação do evento, com a mensagem já montada em texto puro (sem CPF nem chave
-- interna), e enviada só depois do commit; tentativas conta cada envio, inclusive os reenvios do painel. id_pedido NULL
-- é o aviso de reposição (E51), sem pedido (RESTRICT: o pedido não se apaga e o histórico dos e-mails sobrevive).

CREATE TABLE notificacao (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_pedido INT NULL,
    id_campanha INT NULL,
    evento TINYINT NOT NULL,
    email VARCHAR(150) NOT NULL,
    assunto VARCHAR(150) NOT NULL,
    mensagem TEXT NOT NULL,
    situacao TINYINT NOT NULL DEFAULT 0,
    tentativas SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    enviado_em DATETIME NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notificacao_pedido FOREIGN KEY (id_pedido) REFERENCES pedido(id),
    CONSTRAINT fk_notificacao_campanha FOREIGN KEY (id_campanha) REFERENCES campanha(id),
    CONSTRAINT uq_notificacao_campanha UNIQUE (id_campanha, email),
    CONSTRAINT ck_notificacao_evento CHECK (evento IN (1, 2, 3, 4, 5, 6, 7, 8, 9, 10)),
    CONSTRAINT ck_notificacao_situacao CHECK (situacao IN (0, 1, 2)),
    INDEX ix_notificacao_situacao (situacao, criado_em)
) ENGINE=InnoDB;

-- Devolução ou troca (E45; começou como o arrependimento do CDC art. 49 na E15): uma por pedido (UNIQUE em id_pedido: pedir de
-- novo devolve a mesma). protocolo é o recibo do cliente (10 caracteres A-Z e 0-9, não sequencial, gerado no servidor); tipo: 1
-- devolução (reembolso), 2 troca (pedido de troca vinculado, pedido.id_original); categoria (o motivo): 1 arrependimento (7 dias
-- da entrega, art. 49), 2 defeito (90 dias da entrega, art. 26), 3 tamanho, 4 outro (7 dias); situacao: 1 solicitada, 2 recebida
-- (o item chegou à loja), 3 concluída (itens avaliados), 4 recusada (fora das regras, com a justificativa em observacao), 5 troca
-- criada (o pedido de troca já existe). valor_estornar (em reais, calculado na avaliação: itens aceitos e, no arrependimento
-- total, o frete) e valor_estornado (o que já foi devolvido); estorno: NULL nenhum pedido, 1 solicitando, 2 estornado, 3 falha
-- (tentar de novo). Devolução da E15 (sem linhas em solicitacao) vale o pedido todo e segue o estorno do pedido. id_usuario é o
-- cliente que solicitou. Muda só por UPDATE condicional (situacao lida). RESTRICT: pedido e usuário com devolução não se apagam

CREATE TABLE devolucao (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_pedido INT NOT NULL,
    id_usuario INT NOT NULL,
    protocolo CHAR(10) NOT NULL,
    tipo TINYINT NOT NULL DEFAULT 1,
    categoria TINYINT NOT NULL DEFAULT 1,
    motivo VARCHAR(500) NULL,
    situacao TINYINT NOT NULL DEFAULT 1,
    observacao VARCHAR(500) NULL,
    valor_estornar DECIMAL(10,2) NULL,
    valor_estornado DECIMAL(10,2) NOT NULL DEFAULT 0,
    estorno TINYINT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_devolucao_pedido UNIQUE (id_pedido),
    CONSTRAINT uq_devolucao_protocolo UNIQUE (protocolo),
    CONSTRAINT fk_devolucao_pedido FOREIGN KEY (id_pedido) REFERENCES pedido(id),
    CONSTRAINT fk_devolucao_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id),
    CONSTRAINT ck_devolucao_situacao CHECK (situacao IN (1, 2, 3, 4, 5)),
    CONSTRAINT ck_devolucao_tipo CHECK (tipo IN (1, 2)),
    CONSTRAINT ck_devolucao_categoria CHECK (categoria IN (1, 2, 3, 4)),
    CONSTRAINT ck_devolucao_estorno CHECK (estorno IS NULL OR estorno IN (1, 2, 3)),
    CONSTRAINT ck_devolucao_valores CHECK ((valor_estornar IS NULL OR valor_estornar >= 0) AND valor_estornado >= 0),
    CONSTRAINT ck_devolucao_protocolo CHECK (protocolo REGEXP '^[A-Z0-9]{10}$'),
    INDEX ix_devolucao_situacao (situacao, criado_em)
) ENGINE=InnoDB;

-- Itens que o cliente pediu para devolver ou trocar (E45), um por item do pedido: quantidade pedida (até a comprada), id_variacao
-- é a variação desejada na troca (mesmo produto, outra cor ou tamanho; NULL na devolução) e a avaliação do painel: aceita (quantas
-- unidades a loja aceita) e voltou (quantas dessas voltam ao estoque; o resto é avaria). Ambas NULL até avaliar. A peça da troca
-- só é baixada do estoque quando o painel cria o pedido de troca, não na solicitação. RESTRICT: devolução e item não se apagam
CREATE TABLE solicitacao (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_devolucao INT NOT NULL,
    id_item INT NOT NULL,
    quantidade INT UNSIGNED NOT NULL,
    id_variacao INT NULL,
    aceita INT UNSIGNED NULL,
    voltou INT UNSIGNED NULL,
    CONSTRAINT uq_solicitacao_item UNIQUE (id_devolucao, id_item),
    CONSTRAINT fk_solicitacao_devolucao FOREIGN KEY (id_devolucao) REFERENCES devolucao(id),
    CONSTRAINT fk_solicitacao_item FOREIGN KEY (id_item) REFERENCES item(id),
    CONSTRAINT fk_solicitacao_variacao FOREIGN KEY (id_variacao) REFERENCES variacao(id) ON DELETE SET NULL,
    CONSTRAINT ck_solicitacao_quantidade CHECK (quantidade >= 1),
    CONSTRAINT ck_solicitacao_avaliacao CHECK ((aceita IS NULL AND voltou IS NULL) OR (aceita IS NOT NULL AND voltou IS NOT NULL AND aceita <= quantidade AND voltou <= aceita))
) ENGINE=InnoDB;

-- Avaliações dos produtos (E54): uma por item comprado (UNIQUE id_item) e só de item entregue, escrita pelo dono do pedido.
-- situacao 1 pendente, 2 aprovada (pública), 3 recusada; motivo (só o cliente e o painel veem) justifica a recusa; resposta é a
-- resposta pública da loja. Texto puro: quem exibe escapa. id_produto RESTRICT: só existe avaliação de produto vendido, e produto
-- com venda não é excluído (arquive); nada se apaga em cascata (a conta excluída é anonimizada e a avaliação fica)
CREATE TABLE avaliacao (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_item INT NOT NULL,
    id_produto INT NOT NULL,
    id_usuario INT NOT NULL,
    nota TINYINT NOT NULL,
    comentario VARCHAR(1000) NULL,
    situacao TINYINT NOT NULL DEFAULT 1,
    motivo VARCHAR(300) NULL,
    resposta VARCHAR(1000) NULL,
    respondido_em DATETIME NULL,
    moderado_em DATETIME NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_avaliacao_item UNIQUE (id_item),
    CONSTRAINT fk_avaliacao_item FOREIGN KEY (id_item) REFERENCES item(id),
    CONSTRAINT fk_avaliacao_produto FOREIGN KEY (id_produto) REFERENCES produto(id),
    CONSTRAINT fk_avaliacao_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id),
    CONSTRAINT ck_avaliacao_nota CHECK (nota BETWEEN 1 AND 5),
    CONSTRAINT ck_avaliacao_situacao CHECK (situacao IN (1, 2, 3)),
    INDEX ix_avaliacao_produto (id_produto, situacao, criado_em),
    INDEX ix_avaliacao_situacao (situacao, criado_em),
    INDEX ix_avaliacao_usuario (id_usuario)
) ENGINE=InnoDB;

-- Dúvidas dos clientes sobre os produtos (E58): pergunta em texto puro (até 500) feita por cliente logado; situacao 1 pendente,
-- 2 publicada (pública, com a resposta da loja), 3 recusada (não publicada). id_respondente é o administrador que respondeu.
-- RESTRICT: produto e usuário com dúvida não se apagam por aqui (a conta excluída é anonimizada e a dúvida fica); o produto
-- apagado (sem venda) leva as dúvidas em cascata
CREATE TABLE duvida (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_produto INT NOT NULL,
    id_usuario INT NOT NULL,
    pergunta VARCHAR(500) NOT NULL,
    resposta TEXT NULL,
    id_respondente INT NULL,
    situacao TINYINT NOT NULL DEFAULT 1,
    respondido_em DATETIME NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_duvida_produto FOREIGN KEY (id_produto) REFERENCES produto(id) ON DELETE CASCADE,
    CONSTRAINT fk_duvida_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id),
    CONSTRAINT fk_duvida_respondente FOREIGN KEY (id_respondente) REFERENCES usuario(id),
    CONSTRAINT ck_duvida_situacao CHECK (situacao IN (1, 2, 3)),
    INDEX ix_duvida_produto (id_produto, situacao, criado_em),
    INDEX ix_duvida_situacao (situacao, criado_em),
    INDEX ix_duvida_usuario (id_usuario, situacao)
) ENGINE=InnoDB;

-- Atendimento (E58): chamado do cliente com protocolo (10 caracteres A-Z e 0-9, o recibo) e o pedido opcional (do próprio cliente,
-- conferido no controller). categoria: 1 pedido e entrega, 2 troca e devolução, 3 produto, 4 pagamento, 5 outro; situacao: 1 aguardando
-- a loja, 2 respondido (aguardando o cliente), 3 encerrado. prazo_em é o prazo da loja responder (5 dias corridos da última mensagem
-- do cliente; Decreto 7.962/2013, art. 4º, V), NULL fora do "aguardando a loja". A situação e o prazo mudam só por UPDATE condicional.
-- RESTRICT: usuário e pedido com chamado não se apagam (a conta excluída é anonimizada e o histórico de atendimento fica)
CREATE TABLE chamado (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
    id_pedido INT NULL,
    protocolo CHAR(10) NOT NULL,
    assunto VARCHAR(150) NOT NULL,
    categoria TINYINT NOT NULL,
    situacao TINYINT NOT NULL DEFAULT 1,
    prazo_em DATETIME NULL,
    respondido_em DATETIME NULL,
    encerrado_em DATETIME NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_chamado_protocolo UNIQUE (protocolo),
    CONSTRAINT fk_chamado_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id),
    CONSTRAINT fk_chamado_pedido FOREIGN KEY (id_pedido) REFERENCES pedido(id),
    CONSTRAINT ck_chamado_protocolo CHECK (protocolo REGEXP '^[A-Z0-9]{10}$'),
    CONSTRAINT ck_chamado_categoria CHECK (categoria IN (1, 2, 3, 4, 5)),
    CONSTRAINT ck_chamado_situacao CHECK (situacao IN (1, 2, 3)),
    INDEX ix_chamado_usuario (id_usuario, criado_em),
    INDEX ix_chamado_situacao (situacao, prazo_em)
) ENGINE=InnoDB;

-- Mensagens do chamado (E58): texto puro (quem exibe escapa); o autor é o cliente ou um administrador (a API mostra "Loja"). Só se insere
CREATE TABLE mensagem (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_chamado INT NOT NULL,
    id_usuario INT NOT NULL,
    texto TEXT NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_mensagem_chamado FOREIGN KEY (id_chamado) REFERENCES chamado(id),
    CONSTRAINT fk_mensagem_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id),
    INDEX ix_mensagem_chamado (id_chamado, criado_em)
) ENGINE=InnoDB;

-- Fotos da devolução (E45, até 3) e da avaliação (E54, até 3): só o nome gerado no servidor; o arquivo fica na pasta privada de
-- fora de public/ (subpasta devolucao ou avaliacao) e só sai pela rota que confere o dono ou o administrador (a foto de avaliação
-- aprovada é pública). Exatamente uma das duas chaves está preenchida
CREATE TABLE foto (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_devolucao INT NULL,
    id_avaliacao INT NULL,
    arquivo VARCHAR(100) NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_foto_arquivo UNIQUE (arquivo),
    CONSTRAINT fk_foto_devolucao FOREIGN KEY (id_devolucao) REFERENCES devolucao(id),
    CONSTRAINT fk_foto_avaliacao FOREIGN KEY (id_avaliacao) REFERENCES avaliacao(id),
    CONSTRAINT ck_foto_dono CHECK ((id_devolucao IS NULL) <> (id_avaliacao IS NULL)),
    INDEX ix_foto_devolucao (id_devolucao),
    INDEX ix_foto_avaliacao (id_avaliacao)
) ENGINE=InnoDB;

-- Histórico de tentativas (tipo: 1 senha, 2 cadastro, 3 recuperação de senha), usado nos limites por e-mail e IP.
-- Guarda 180 dias (ModelLogin::DIAS_RETENCAO)

CREATE TABLE login (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(150) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    tipo TINYINT NOT NULL DEFAULT 1,
    sucesso TINYINT NOT NULL DEFAULT 0,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX ix_login_email_ip (email, ip, tipo, sucesso, criado_em),
    INDEX ix_login_ip (ip, tipo, criado_em, sucesso),
    INDEX ix_login_criado_em (criado_em),
    CONSTRAINT ck_login_tipo CHECK (tipo IN (1, 2, 3, 4)),
    CONSTRAINT ck_login_sucesso CHECK (sucesso IN (0, 1))
) ENGINE=InnoDB;

-- Tokens de acesso (tipo: 1 manter conectado, 2 redefinição de senha, 3 confirmação do e-mail, 4 troca de e-mail). Guarda só o hash do validador

CREATE TABLE token (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
    tipo TINYINT NOT NULL,
    seletor CHAR(24) NOT NULL,
    validador CHAR(64) NOT NULL,
    expira_em DATETIME NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_token_seletor UNIQUE (seletor),
    CONSTRAINT fk_token_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id) ON DELETE CASCADE,
    CONSTRAINT ck_token_tipo CHECK (tipo IN (1, 2, 3, 4)),
    INDEX ix_token_usuario_tipo (id_usuario, tipo, criado_em),
    INDEX ix_token_expira_em (expira_em)
) ENGINE=InnoDB;

-- Códigos de recuperação das duas etapas (E17): 10 por usuário, de uso único (entrar sem o celular). Guarda só o hash SHA-256
-- do código normalizado; usar apaga a linha. Gerar novos apaga os anteriores; desativar as duas etapas apaga todos.

CREATE TABLE recuperacao (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
    codigo CHAR(64) NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_recuperacao_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id) ON DELETE CASCADE,
    INDEX ix_recuperacao_usuario (id_usuario, codigo)
) ENGINE=InnoDB;

-- Endereços salvos do cliente (E34): até 5 por cliente (regra do controller), um só padrão. O pedido continua com a fotografia
-- do endereço: nenhuma tabela aponta para esta. Os tamanhos e o formato do CEP são os do pedido

CREATE TABLE endereco (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
    apelido VARCHAR(30) NULL,
    cep CHAR(8) NOT NULL,
    logradouro VARCHAR(150) NOT NULL,
    numero VARCHAR(20) NOT NULL,
    complemento VARCHAR(100) NULL,
    bairro VARCHAR(100) NOT NULL,
    cidade VARCHAR(100) NOT NULL,
    uf CHAR(2) NOT NULL,
    padrao TINYINT NOT NULL DEFAULT 0,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_endereco_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id) ON DELETE CASCADE,
    CONSTRAINT ck_endereco_cep CHECK (cep REGEXP '^[0-9]{8}$'),
    CONSTRAINT ck_endereco_uf CHECK (uf REGEXP '^[A-Z]{2}$'),
    CONSTRAINT ck_endereco_padrao CHECK (padrao IN (0, 1)),
    INDEX ix_endereco_usuario (id_usuario, padrao)
) ENGINE=InnoDB;

-- Banner da vitrine (registro único editado no painel; exibir: 0 oculto, 1 visível)
-- Fundo em degradê de cor_inicial para cor_final; altura mínima e tamanhos das letras em pixels; negrito/itálico: 0 não, 1 sim

CREATE TABLE banner (
    id INT AUTO_INCREMENT PRIMARY KEY,
    etiqueta VARCHAR(40) NOT NULL,
    titulo VARCHAR(80) NOT NULL,
    texto VARCHAR(200) NOT NULL,
    exibir TINYINT NOT NULL DEFAULT 1,
    cor_inicial CHAR(7) NOT NULL DEFAULT '#ffe4d1',
    cor_final CHAR(7) NOT NULL DEFAULT '#ffdfeb',
    seguir_inicial TINYINT NOT NULL DEFAULT 0,
    percentual_inicial DECIMAL(4,1) NOT NULL DEFAULT 18.0,
    seguir_final TINYINT NOT NULL DEFAULT 0,
    percentual_final DECIMAL(4,1) NOT NULL DEFAULT 10.0,
    altura SMALLINT NOT NULL DEFAULT 200,
    tamanho_etiqueta TINYINT NOT NULL DEFAULT 11,
    tamanho_titulo TINYINT NOT NULL DEFAULT 45,
    tamanho_texto TINYINT NOT NULL DEFAULT 16,
    negrito_etiqueta TINYINT NOT NULL DEFAULT 1,
    negrito_titulo TINYINT NOT NULL DEFAULT 1,
    negrito_texto TINYINT NOT NULL DEFAULT 0,
    italico_etiqueta TINYINT NOT NULL DEFAULT 0,
    italico_titulo TINYINT NOT NULL DEFAULT 0,
    italico_texto TINYINT NOT NULL DEFAULT 0,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT ck_banner_exibir CHECK (exibir IN (0, 1)),
    CONSTRAINT ck_banner_altura CHECK (altura BETWEEN 100 AND 600),
    CONSTRAINT ck_banner_tamanho_etiqueta CHECK (tamanho_etiqueta BETWEEN 9 AND 24),
    CONSTRAINT ck_banner_tamanho_titulo CHECK (tamanho_titulo BETWEEN 20 AND 72),
    CONSTRAINT ck_banner_tamanho_texto CHECK (tamanho_texto BETWEEN 12 AND 32)
) ENGINE=InnoDB;

-- Dados da loja (registro único): nome, sigla (mostrada sem logo; vazia, usa as duas primeiras letras do nome), texto do rodapé
-- (rodapé), logo (nome do arquivo enviado)
-- e cor principal (botões, links, destaques; os tons derivados saem dela no CSS)
-- Filtros exibidos no catálogo (busca, tamanho, modelagem, categoria e cor): 0 oculto, 1 visível
-- WhatsApp: celular só com dígitos (DDI + DDD + número; sem número o botão avisa que está indisponível), frase do botão
-- flutuante e mensagem do botão do modal do produto (variáveis {produto}, {cor}, {tamanho} e {modelagem})
-- Modal do produto no catálogo: modal_* liga (1) ou desliga (0) cada informação; modal_texto_* são as frases fixas

CREATE TABLE loja (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(40) NOT NULL,
    sigla VARCHAR(4) NULL,
    texto_rodape VARCHAR(60) NULL,
    logo VARCHAR(40) NULL,
    cor_principal CHAR(7) NOT NULL DEFAULT '#e8620f',
    -- Fundos da página e de cards/menus: cor fixa ou a cor principal misturada com branco (seguir = 1, percentual 0 a 100)
    cor_pagina CHAR(7) NOT NULL DEFAULT '#ffffff',
    seguir_pagina TINYINT NOT NULL DEFAULT 1,
    percentual_pagina DECIMAL(4,1) NOT NULL DEFAULT 3.5,
    cor_cards CHAR(7) NOT NULL DEFAULT '#ffffff',
    seguir_cards TINYINT NOT NULL DEFAULT 0,
    percentual_cards DECIMAL(4,1) NOT NULL DEFAULT 3.0,
    fonte VARCHAR(40) NOT NULL DEFAULT 'Plus Jakarta Sans',
    tamanho_fonte TINYINT NOT NULL DEFAULT 16,
    filtro_busca TINYINT NOT NULL DEFAULT 1,
    filtro_tamanho TINYINT NOT NULL DEFAULT 1,
    filtro_modelagem TINYINT NOT NULL DEFAULT 0,
    filtro_categoria TINYINT NOT NULL DEFAULT 1,
    filtro_cor TINYINT NOT NULL DEFAULT 0,
    filtro_ordem TINYINT NOT NULL DEFAULT 1,
    filtro_preco TINYINT NOT NULL DEFAULT 1,
    whatsapp VARCHAR(13) NULL,
    instagram VARCHAR(30) NULL,
    razao_social VARCHAR(100) NULL,
    documento VARCHAR(14) NULL,
    cep CHAR(8) NULL,
    logradouro VARCHAR(150) NULL,
    numero VARCHAR(20) NULL,
    complemento VARCHAR(100) NULL,
    bairro VARCHAR(100) NULL,
    cidade VARCHAR(100) NULL,
    uf CHAR(2) NULL,
    email_contato VARCHAR(150) NULL,
    telefone_contato VARCHAR(13) NULL,
    -- Exibição: paginas liga/desliga todas as páginas institucionais; legais liga/desliga os dados legais e legais_* cada item (o endereço é um item só). Desligado = só some das telas e e-mails; o dado continua salvo
    paginas TINYINT NOT NULL DEFAULT 1,
    legais TINYINT NOT NULL DEFAULT 1,
    legais_razao_social TINYINT NOT NULL DEFAULT 1,
    legais_documento TINYINT NOT NULL DEFAULT 1,
    legais_endereco TINYINT NOT NULL DEFAULT 1,
    legais_email TINYINT NOT NULL DEFAULT 1,
    legais_telefone TINYINT NOT NULL DEFAULT 1,
    mensagem_flutuante VARCHAR(200) NOT NULL DEFAULT 'Olá! Tenho uma dúvida sobre as camisetas.',
    mensagem_produto VARCHAR(200) NOT NULL DEFAULT 'Olá! Tenho interesse no produto {produto}, cor {cor}, tamanho {tamanho}.',
    modal_imagens TINYINT NOT NULL DEFAULT 1,
    modal_preco TINYINT NOT NULL DEFAULT 1,
    modal_oferta TINYINT NOT NULL DEFAULT 1,
    modal_sku TINYINT NOT NULL DEFAULT 0,
    modal_modelagem TINYINT NOT NULL DEFAULT 0,
    modal_descricao TINYINT NOT NULL DEFAULT 0,
    modal_cores TINYINT NOT NULL DEFAULT 1,
    modal_tamanhos TINYINT NOT NULL DEFAULT 1,
    modal_etiqueta TINYINT NOT NULL DEFAULT 1,
    modal_informativo TINYINT NOT NULL DEFAULT 1,
    modal_botao TINYINT NOT NULL DEFAULT 1,
    modal_texto_etiqueta VARCHAR(40) NOT NULL DEFAULT 'Detalhes do produto',
    modal_texto_oferta VARCHAR(20) NOT NULL DEFAULT 'Oferta',
    modal_texto_informativo VARCHAR(120) NOT NULL DEFAULT 'Opções desabilitadas estão sem estoque no momento.',
    modal_texto_botao VARCHAR(40) NOT NULL DEFAULT 'Consultar pelo WhatsApp',
    card_preco TINYINT NOT NULL DEFAULT 1,
    card_desconto TINYINT NOT NULL DEFAULT 1,
    card_selo TINYINT NOT NULL DEFAULT 1,
    card_cores TINYINT NOT NULL DEFAULT 1,
    card_tamanhos TINYINT NOT NULL DEFAULT 1,
    card_modelagem TINYINT NOT NULL DEFAULT 0,
    card_sku TINYINT NOT NULL DEFAULT 0,
    card_descricao TINYINT NOT NULL DEFAULT 0,
    card_oferta TINYINT NOT NULL DEFAULT 0,
    card_segunda_imagem TINYINT NOT NULL DEFAULT 0,
    card_ultimas TINYINT NOT NULL DEFAULT 0,
    card_texto_oferta VARCHAR(20) NOT NULL DEFAULT 'Oferta',
    card_posicao_oferta VARCHAR(20) NOT NULL DEFAULT 'superior-esquerdo',
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT ck_loja_documento CHECK (documento IS NULL OR documento REGEXP '^([0-9]{11}|[0-9]{14})$'),
    CONSTRAINT ck_loja_cep CHECK (cep IS NULL OR cep REGEXP '^[0-9]{8}$'),
    CONSTRAINT ck_loja_telefone_contato CHECK (telefone_contato IS NULL OR telefone_contato REGEXP '^[0-9]{12,13}$')
) ENGINE=InnoDB;

-- Dados legais da loja (colunas de razao_social a telefone_contato de loja): razao_social é o nome legal (para CPF, o nome do
-- responsável), documento é o CPF ou o CNPJ só dígitos, e o endereço e o contato aparecem no rodapé e nos e-mails.
-- Páginas institucionais editáveis no painel (texto puro): slug fixo (termos, privacidade, trocas, entrega, contato). A versao
-- sobe a cada gravação e o pedido guarda as versões de termos e privacidade aceitas na compra.

CREATE TABLE pagina (
    id INT AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(20) NOT NULL,
    titulo VARCHAR(100) NOT NULL,
    conteudo TEXT NOT NULL,
    versao INT NOT NULL DEFAULT 1,
    ativo TINYINT NOT NULL DEFAULT 1,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_pagina_slug UNIQUE (slug),
    CONSTRAINT ck_pagina_slug CHECK (slug IN ('termos', 'privacidade', 'trocas', 'entrega', 'contato')),
    CONSTRAINT ck_pagina_versao CHECK (versao >= 1),
    CONSTRAINT ck_pagina_ativo CHECK (ativo IN (0, 1))
) ENGINE=InnoDB;

-- Perguntas frequentes (E43): pergunta e resposta em texto puro (linha em branco separa parágrafos), na ordem de "ordem". A tela
-- /perguntas e o link do rodapé só existem se houver alguma ativa. Funcionalidade isolada: dá para desligá-la sem mexer no resto.
CREATE TABLE pergunta (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pergunta VARCHAR(200) NOT NULL,
    resposta TEXT NOT NULL,
    ordem INT NOT NULL DEFAULT 0,
    ativo TINYINT NOT NULL DEFAULT 1,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT ck_pergunta_ativo CHECK (ativo IN (0, 1)),
    INDEX ix_pergunta_ordem (ordem, id)
) ENGINE=InnoDB;

-- Home configurável (E42): seções de produtos exibidas acima da lista do catálogo. tipo: 1 novidades, 2 ofertas, 3 mais vendidos,
-- 4 manual (os produtos ficam em destaque, na ordem de destaque.ordem). Funcionalidade isolada: sem seção ativa o catálogo é só a lista.
CREATE TABLE secao (
    id INT AUTO_INCREMENT PRIMARY KEY,
    titulo VARCHAR(60) NOT NULL,
    tipo TINYINT NOT NULL,
    ordem INT NOT NULL DEFAULT 0,
    ativo TINYINT NOT NULL DEFAULT 1,
    limite TINYINT NOT NULL DEFAULT 8,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT ck_secao_tipo CHECK (tipo IN (1, 2, 3, 4)),
    CONSTRAINT ck_secao_ativo CHECK (ativo IN (0, 1)),
    CONSTRAINT ck_secao_limite CHECK (limite BETWEEN 1 AND 20),
    INDEX ix_secao_ordem (ordem, id)
) ENGINE=InnoDB;

-- Produtos escolhidos à mão de uma seção do tipo manual (ordem 1..n). Produto fora da loja (rascunho, arquivado) ou sem disponível
-- some da seção na leitura; o destaque continua gravado.
CREATE TABLE destaque (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_secao INT NOT NULL,
    id_produto INT NOT NULL,
    ordem INT NOT NULL DEFAULT 0,
    CONSTRAINT fk_destaque_secao FOREIGN KEY (id_secao) REFERENCES secao (id) ON DELETE CASCADE,
    CONSTRAINT fk_destaque_produto FOREIGN KEY (id_produto) REFERENCES produto (id) ON DELETE CASCADE,
    CONSTRAINT uq_destaque_secao_produto UNIQUE (id_secao, id_produto)
) ENGINE=InnoDB;

-- Auditoria do painel (E16): quem mudou o quê. Só se insere: a aplicação nunca altera nem apaga uma linha (registro imutável;
-- a PersistenciaAuditoria recusa altera e delete). É gravada na mesma transação da mudança, então a mudança só vale com o
-- registro. id_usuario NULL = Sistema. acao é uma das constantes de ModelAuditoria (ex.: produto.preco, pedido.cancelar);
-- entidade e id_entidade apontam o registro (produto, usuario, conta, recebimento, transportadora, pedido, devolucao).
-- antes e depois são JSON com só os campos que importam, já mascarados (chave PIX e documento mostram só o final) e nunca com
-- CPF completo, senha, hash, token ou chave PIX inteira; NULL = não havia (cadastro) ou não há mais (remoção). Separada do
-- historico (linha do tempo do pedido, visível ao cliente): a auditoria aparece só no painel.

CREATE TABLE auditoria (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NULL,
    acao VARCHAR(30) NOT NULL,
    entidade VARCHAR(20) NOT NULL,
    id_entidade INT NULL,
    antes TEXT NULL,
    depois TEXT NULL,
    ip VARCHAR(45) NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_auditoria_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id),
    CONSTRAINT ck_auditoria_antes CHECK (antes IS NULL OR JSON_VALID(antes)),
    CONSTRAINT ck_auditoria_depois CHECK (depois IS NULL OR JSON_VALID(depois)),
    INDEX ix_auditoria_criado (criado_em),
    INDEX ix_auditoria_entidade (entidade, id_entidade),
    INDEX ix_auditoria_usuario (id_usuario, criado_em)
) ENGINE=InnoDB;

-- Incidentes de segurança (E36, LGPD): registro do que aconteceu, dos dados afetados, das medidas e das comunicações à ANPD e aos
-- titulares (datas; NULL = não comunicado). Só o administrador com papel Dono lê e grava. Nunca se exclui.
-- id_usuario é quem registrou.

CREATE TABLE incidente (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ocorrido_em DATETIME NOT NULL,
    descricao VARCHAR(2000) NOT NULL,
    dados VARCHAR(500) NOT NULL,
    medidas VARCHAR(2000) NOT NULL,
    anpd_em DATE NULL,
    titulares_em DATE NULL,
    id_usuario INT NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_incidente_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id),
    INDEX ix_incidente_ocorrido (ocorrido_em)
) ENGINE=InnoDB;

-- Funcionalidades liga/desliga (F03, D31): uma linha por funcionalidade opcional da lista fixa de ModelFuncionalidade (chave), ligada
-- ou não. Chave sem linha vale como ligada. O núcleo (catálogo, carrinho, checkout, pedidos, produtos, estoque, usuários, auditoria e
-- o arrependimento do CDC) não entra aqui e nunca desliga. Desligar só esconde: nenhum dado é apagado.
CREATE TABLE funcionalidade (
    id INT AUTO_INCREMENT PRIMARY KEY,
    chave VARCHAR(30) NOT NULL,
    ativo TINYINT NOT NULL DEFAULT 1,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_funcionalidade_chave UNIQUE (chave),
    CONSTRAINT ck_funcionalidade_chave CHECK (REGEXP_LIKE(chave, '^[a-z_]{2,30}$', 'c')),
    CONSTRAINT ck_funcionalidade_ativo CHECK (ativo IN (0, 1))
) ENGINE=InnoDB;
