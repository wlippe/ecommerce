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
    CONSTRAINT uq_modelagem_nome UNIQUE (nome)
) ENGINE=InnoDB;

CREATE TABLE cor (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(30) NOT NULL,
    hex CHAR(7) NOT NULL,
    CONSTRAINT uq_cor_nome UNIQUE (nome)
) ENGINE=InnoDB;

-- Usuários (tipo: 0 admin, 1 cliente). verificado_em: quando o e-mail foi confirmado (NULL = não confirmado)
-- Duas etapas do administrador (E17): totp_segredo é o segredo TOTP cifrado (sodium_crypto_secretbox com a CHAVE_TOTP do
-- config.php, base64 de nonce + cifra); totp_ativo_em, quando foi ativado (NULL = desativado); totp_passo, o último passo de
-- 30 s aceito (o mesmo código não vale duas vezes). As três ficam NULL juntas.

CREATE TABLE usuario (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    senha VARCHAR(255) NOT NULL,
    tipo TINYINT NOT NULL DEFAULT 1,
    verificado_em DATETIME NULL,
    totp_segredo VARCHAR(255) NULL,
    totp_ativo_em DATETIME NULL,
    totp_passo BIGINT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_usuario_email UNIQUE (email),
    CONSTRAINT ck_usuario_totp CHECK ((totp_segredo IS NULL AND totp_ativo_em IS NULL) OR (totp_segredo IS NOT NULL AND totp_ativo_em IS NOT NULL))
) ENGINE=InnoDB;

-- Produto (status: 0 rascunho, 1 publicado, 2 arquivado: fora da loja, mas mantém pedidos e histórico). Peso em kg e
-- medidas em cm do produto embalado, usados na cotação do frete; o padrão é o de uma camiseta dobrada (0,300 kg, 2 x 20 x 30 cm)

CREATE TABLE produto (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    sku VARCHAR(30) NULL,
    id_modelagem INT NULL,
    preco DECIMAL(10,2) NOT NULL,
    preco_promocional DECIMAL(10,2) NULL,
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
    CONSTRAINT ck_produto_preco CHECK (preco >= 0),
    CONSTRAINT ck_produto_preco_promocional CHECK (preco_promocional IS NULL OR preco_promocional >= 0),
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

-- Sacola do visitante: uma linha por item. chave é o hash SHA-256 do token do cookie LUCISACOLA (o token só fica
-- no navegador); a chave única (chave, id_variacao) também serve de índice da chave

CREATE TABLE sacola (
    id INT AUTO_INCREMENT PRIMARY KEY,
    chave CHAR(64) NOT NULL,
    id_variacao INT NOT NULL,
    quantidade INT UNSIGNED NOT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_sacola UNIQUE (chave, id_variacao),
    CONSTRAINT fk_sacola_variacao FOREIGN KEY (id_variacao) REFERENCES variacao(id) ON DELETE CASCADE,
    CONSTRAINT ck_sacola_quantidade CHECK (quantidade >= 1)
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

-- Meios de pagamento do checkout (tipo: 1 PIX com confirmação manual; reservados para depois: 2 PIX automático, 3 cartão,
-- 4 boleto). nome e instrucoes aparecem para o cliente; o PIX manual só fica ativo com uma conta (id_conta, que não pode
-- ser excluída enquanto estiver em uso)

CREATE TABLE recebimento (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tipo TINYINT NOT NULL,
    nome VARCHAR(40) NOT NULL,
    instrucoes VARCHAR(500) NULL,
    ordem TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ativo TINYINT NOT NULL DEFAULT 0,
    id_conta INT NULL,
    CONSTRAINT fk_recebimento_conta FOREIGN KEY (id_conta) REFERENCES conta(id),
    CONSTRAINT ck_recebimento_tipo CHECK (tipo IN (1)),
    CONSTRAINT ck_recebimento_ativo CHECK (ativo IN (0, 1)),
    CONSTRAINT ck_recebimento_ordem CHECK (ordem <= 99),
    CONSTRAINT ck_recebimento_pix CHECK (tipo <> 1 OR ativo = 0 OR id_conta IS NOT NULL)
) ENGINE=InnoDB;

-- Pedidos (situacao: 1 aguardando pagamento, 2 pago, 3 cancelado, 4 expirado, 5 revisão, 6 concluído; pagamento_situacao:
-- 1 pendente, 2 aprovado, 3 estorno pendente, 4 estornado; envio_situacao: NULL antes do pagamento, 1 aguardando, 2 separando,
-- 3 postado, 4 entregue, 5 devolução; as três só mudam por UPDATE condicional (E13). pagamento: o tipo do
-- meio escolhido, o mesmo de recebimento.tipo). Fotografia da compra: comprador, endereço, frete, pagamento e valores são
-- copiados aqui e nunca relidos do cadastro (recebimento, instrucoes e pix_* guardam o meio e a conta PIX daquele momento;
-- local_retirada, o endereço e o horário da retirada). chave é a idempotência (UUID gerado pela tela a cada tentativa),
-- única por cliente. Na retirada o endereço fica NULL.
-- subtotal_bruto soma os preços normais; desconto é a economia das promoções; total = subtotal_bruto - desconto + frete.
-- termos_versao e privacidade_versao: versões das páginas aceitas na compra (NULL nos pedidos anteriores ao aceite e quando a página estava desativada)
-- rastreio, nota_numero/nota_chave (NF-e de 44 dígitos) e as datas pago_em, postado_em, entregue_em e cancelado_em são do painel

CREATE TABLE pedido (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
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
    CONSTRAINT fk_pedido_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id),
    CONSTRAINT fk_pedido_transportadora FOREIGN KEY (id_transportadora) REFERENCES transportadora(id) ON DELETE SET NULL,
    CONSTRAINT fk_pedido_recebimento FOREIGN KEY (id_recebimento) REFERENCES recebimento(id) ON DELETE SET NULL,
    CONSTRAINT ck_pedido_situacao CHECK (situacao IN (1, 2, 3, 4, 5, 6)),
    CONSTRAINT ck_pedido_pagamento_situacao CHECK (pagamento_situacao IN (1, 2, 3, 4)),
    CONSTRAINT ck_pedido_envio_situacao CHECK (envio_situacao IS NULL OR envio_situacao IN (1, 2, 3, 4, 5)),
    CONSTRAINT ck_pedido_envio_pago CHECK (envio_situacao IS NULL OR pagamento_situacao <> 1),
    CONSTRAINT ck_pedido_nota_numero CHECK (nota_numero IS NULL OR nota_numero REGEXP '^[0-9]{1,9}$'),
    CONSTRAINT ck_pedido_nota_chave CHECK (nota_chave IS NULL OR nota_chave REGEXP '^[0-9]{44}$'),
    CONSTRAINT ck_pedido_pagamento CHECK (pagamento IN (1)),
    CONSTRAINT ck_pedido_pix_tipo CHECK (pix_tipo IS NULL OR pix_tipo IN (1, 2, 3, 4, 5)),
    CONSTRAINT ck_pedido_pix CHECK (pagamento <> 1 OR (pix_titular IS NOT NULL AND pix_tipo IS NOT NULL AND pix_chave IS NOT NULL)),
    CONSTRAINT ck_pedido_retirada CHECK (retirada IN (0, 1)),
    CONSTRAINT ck_pedido_aceite CHECK ((termos_versao IS NULL OR termos_versao >= 1) AND (privacidade_versao IS NULL OR privacidade_versao >= 1)),
    CONSTRAINT ck_pedido_cpf CHECK (cpf REGEXP '^[0-9]{11}$'),
    CONSTRAINT ck_pedido_telefone CHECK (telefone REGEXP '^[0-9]{10,11}$'),
    CONSTRAINT ck_pedido_cep CHECK (cep IS NULL OR cep REGEXP '^[0-9]{8}$'),
    CONSTRAINT ck_pedido_endereco CHECK (retirada = 1 OR (cep IS NOT NULL AND logradouro IS NOT NULL AND numero IS NOT NULL
        AND bairro IS NOT NULL AND cidade IS NOT NULL AND uf IS NOT NULL)),
    CONSTRAINT ck_pedido_valores CHECK (subtotal_bruto >= 0 AND desconto >= 0 AND frete >= 0 AND total >= 0),
    INDEX ix_pedido_situacao (situacao, criado_em),
    INDEX ix_pedido_expira (situacao, expira_em),
    INDEX ix_pedido_usuario (id_usuario, criado_em)
) ENGINE=InnoDB;

-- Itens do pedido: fotografia do produto, da cor, do tamanho e dos preços na hora da compra (capa é o nome do arquivo).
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
    quantidade INT UNSIGNED NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    CONSTRAINT fk_item_pedido FOREIGN KEY (id_pedido) REFERENCES pedido(id) ON DELETE CASCADE,
    CONSTRAINT fk_item_variacao FOREIGN KEY (id_variacao) REFERENCES variacao(id) ON DELETE SET NULL,
    CONSTRAINT fk_item_produto FOREIGN KEY (id_produto) REFERENCES produto(id) ON DELETE SET NULL,
    CONSTRAINT ck_item_quantidade CHECK (quantidade >= 1),
    CONSTRAINT ck_item_valores CHECK (preco >= 0 AND preco_normal >= 0 AND subtotal >= 0)
) ENGINE=InnoDB;

-- Reservas de estoque dos pedidos aguardando pagamento (2 h). Disponível = variacao.quantidade menos as reservas com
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

-- Notificações por e-mail dos pedidos (evento: 1 recebido, 2 pago, 3 enviado, 4 cancelado, 5 arrependimento (recibo e recusa da devolução); situacao: 0 pendente, 1 enviado,
-- 2 falha). A linha é gravada na mesma transação do evento, com a mensagem já montada em texto puro (sem CPF nem chave
-- interna), e enviada só depois do commit; tentativas conta cada envio, inclusive os reenvios do painel. id_pedido NULL
-- fica para usos futuros sem pedido (RESTRICT: o pedido não se apaga e o histórico dos e-mails sobrevive).

CREATE TABLE notificacao (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_pedido INT NULL,
    evento TINYINT NOT NULL,
    email VARCHAR(150) NOT NULL,
    assunto VARCHAR(150) NOT NULL,
    mensagem TEXT NOT NULL,
    situacao TINYINT NOT NULL DEFAULT 0,
    tentativas SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    enviado_em DATETIME NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notificacao_pedido FOREIGN KEY (id_pedido) REFERENCES pedido(id),
    CONSTRAINT ck_notificacao_evento CHECK (evento IN (1, 2, 3, 4, 5)),
    CONSTRAINT ck_notificacao_situacao CHECK (situacao IN (0, 1, 2)),
    INDEX ix_notificacao_situacao (situacao, criado_em)
) ENGINE=InnoDB;

-- Devolução por arrependimento (CDC art. 49): uma por pedido (UNIQUE em id_pedido: pedir de novo devolve a mesma). protocolo é o
-- recibo do cliente (10 caracteres A-Z e 0-9, não sequencial, gerado no servidor); situacao: 1 solicitada, 2 recebida (o item
-- chegou à loja), 3 concluída (avaliada; o estorno é manual, no pedido), 4 recusada (fora das regras, com a justificativa em
-- observacao). id_usuario é o cliente que solicitou. Muda só por UPDATE condicional (situacao lida). RESTRICT: pedido e
-- usuário com devolução não se apagam

CREATE TABLE devolucao (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_pedido INT NOT NULL,
    id_usuario INT NOT NULL,
    protocolo CHAR(10) NOT NULL,
    motivo VARCHAR(500) NULL,
    situacao TINYINT NOT NULL DEFAULT 1,
    observacao VARCHAR(500) NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_devolucao_pedido UNIQUE (id_pedido),
    CONSTRAINT uq_devolucao_protocolo UNIQUE (protocolo),
    CONSTRAINT fk_devolucao_pedido FOREIGN KEY (id_pedido) REFERENCES pedido(id),
    CONSTRAINT fk_devolucao_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id),
    CONSTRAINT ck_devolucao_situacao CHECK (situacao IN (1, 2, 3, 4)),
    CONSTRAINT ck_devolucao_protocolo CHECK (protocolo REGEXP '^[A-Z0-9]{10}$'),
    INDEX ix_devolucao_situacao (situacao, criado_em)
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
    CONSTRAINT ck_login_tipo CHECK (tipo IN (1, 2, 3)),
    CONSTRAINT ck_login_sucesso CHECK (sucesso IN (0, 1))
) ENGINE=InnoDB;

-- Tokens de acesso (tipo: 1 manter conectado, 2 redefinição de senha, 3 confirmação do e-mail). Guarda só o hash do validador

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
    CONSTRAINT ck_token_tipo CHECK (tipo IN (1, 2, 3)),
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
-- Filtros exibidos no catálogo (busca, tamanho, modelagem e cor): 0 oculto, 1 visível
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
    filtro_cor TINYINT NOT NULL DEFAULT 0,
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
