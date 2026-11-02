CREATE SCHEMA IF NOT EXISTS luci DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE luci;

-- Opções gerenciadas no painel (Gerenciar tamanhos, modelagens e cores)

CREATE TABLE tamanho (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(6) NOT NULL,
    ordem INT NOT NULL DEFAULT 0,
    CONSTRAINT uq_tamanho_nome UNIQUE (nome)
) ENGINE=InnoDB;

CREATE TABLE modelo (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(30) NOT NULL,
    CONSTRAINT uq_modelo_nome UNIQUE (nome)
) ENGINE=InnoDB;

CREATE TABLE cor (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(30) NOT NULL,
    hex CHAR(7) NOT NULL,
    CONSTRAINT uq_cor_nome UNIQUE (nome)
) ENGINE=InnoDB;

CREATE TABLE categoria (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(50) NOT NULL,
    CONSTRAINT uq_categoria_nome UNIQUE (nome)
) ENGINE=InnoDB;

-- Usuários (tipo: 0 admin, 1 cliente)

CREATE TABLE usuario (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    senha VARCHAR(255) NOT NULL,
    tipo TINYINT NOT NULL DEFAULT 1,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_usuario_email UNIQUE (email)
) ENGINE=InnoDB;

-- Produto (status: 0 rascunho, 1 publicado)

CREATE TABLE produto (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    sku VARCHAR(30) NULL,
    id_categoria INT NULL,
    id_modelo INT NULL,
    preco DECIMAL(10,2) NOT NULL,
    preco_promocional DECIMAL(10,2) NULL,
    status TINYINT NOT NULL DEFAULT 1,
    descricao TEXT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_produto_sku UNIQUE (sku),
    CONSTRAINT fk_produto_categoria FOREIGN KEY (id_categoria) REFERENCES categoria(id),
    CONSTRAINT fk_produto_modelo FOREIGN KEY (id_modelo) REFERENCES modelo(id),
    CONSTRAINT ck_produto_preco CHECK (preco >= 0),
    CONSTRAINT ck_produto_preco_promocional CHECK (preco_promocional IS NULL OR preco_promocional >= 0)
) ENGINE=InnoDB;

-- Imagens do produto (ordem 0 = capa; arquivo é o nome gerado no upload)

CREATE TABLE produto_imagem (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_produto INT NOT NULL,
    arquivo VARCHAR(100) NOT NULL,
    ordem INT NOT NULL DEFAULT 0,
    CONSTRAINT fk_produto_imagem_produto FOREIGN KEY (id_produto) REFERENCES produto(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Variações: estoque por produto x cor x tamanho

CREATE TABLE produto_variacao (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_produto INT NOT NULL,
    id_cor INT NOT NULL,
    id_tamanho INT NOT NULL,
    quantidade INT UNSIGNED NOT NULL DEFAULT 0,
    CONSTRAINT uq_produto_variacao UNIQUE (id_produto, id_cor, id_tamanho),
    CONSTRAINT fk_produto_variacao_produto FOREIGN KEY (id_produto) REFERENCES produto(id) ON DELETE CASCADE,
    CONSTRAINT fk_produto_variacao_cor FOREIGN KEY (id_cor) REFERENCES cor(id),
    CONSTRAINT fk_produto_variacao_tamanho FOREIGN KEY (id_tamanho) REFERENCES tamanho(id)
) ENGINE=InnoDB;

-- Movimentações de estoque (tipo: 1 entrada, 2 saída, 3 ajuste de inventário)

CREATE TABLE estoque_movimentacao (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_variacao INT NOT NULL,
    id_usuario INT NOT NULL,
    tipo TINYINT NOT NULL,
    quantidade INT NOT NULL,
    saldo_resultante INT NOT NULL,
    referencia VARCHAR(100) NULL,
    observacoes TEXT NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_estoque_movimentacao_variacao FOREIGN KEY (id_variacao) REFERENCES produto_variacao(id) ON DELETE CASCADE,
    CONSTRAINT fk_estoque_movimentacao_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id),
    CONSTRAINT ck_estoque_movimentacao_tipo CHECK (tipo IN (1, 2, 3))
) ENGINE=InnoDB;

-- Dados iniciais

INSERT INTO tamanho (nome, ordem) VALUES
    ('PP', 1), ('P', 2), ('M', 3), ('G', 4), ('GG', 5);

INSERT INTO modelo (nome) VALUES
    ('T-shirt'), ('Oversize');

INSERT INTO cor (nome, hex) VALUES
    ('Preto', '#000000'), ('Branco', '#ffffff');

INSERT INTO categoria (nome) VALUES
    ('Básicas'), ('Minimalistas'), ('Estampadas'), ('Casual');
