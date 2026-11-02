-- Dados padrão da loja. Rodar depois de criar_tabelas.sql.

USE luci;

INSERT INTO tamanho (nome, ordem) VALUES
    ('PP', 1), ('P', 2), ('M', 3), ('G', 4), ('GG', 5);

INSERT INTO modelo (nome) VALUES
    ('T-shirt'), ('Oversize');

INSERT INTO cor (nome, hex) VALUES
    ('Preto', '#000000'), ('Branco', '#ffffff');

-- Administrador inicial (tipo 0). Antes de rodar, troque o e-mail e gere o hash da senha com:
-- php -r "echo password_hash('SuaSenhaForte1', PASSWORD_DEFAULT);"
INSERT INTO usuario (nome, email, senha, tipo) VALUES
    ('Administrador', 'admin@exemplo.com.br', 'COLE_AQUI_O_HASH_GERADO', 0);
