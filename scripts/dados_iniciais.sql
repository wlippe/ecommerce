-- Dados padrão da loja. Rodar depois de criar_tabelas.sql.

USE luci;

INSERT INTO tamanho (nome, ordem) VALUES
    ('PP', 1), ('P', 2), ('M', 3), ('G', 4), ('GG', 5);

INSERT INTO modelo (nome) VALUES
    ('T-shirt'), ('Oversize');

INSERT INTO cor (nome, hex) VALUES
    ('Preto', '#000000'), ('Branco', '#ffffff');

INSERT INTO categoria (nome) VALUES
    ('Básicas'), ('Minimalistas'), ('Estampadas'), ('Casual');

-- Administrador inicial (tipo 0). A senha está só como hash do password_hash.
INSERT INTO usuario (nome, email, senha, tipo) VALUES
    ('Lucineia Oliveira', 'lucineiaoliveiraa@hotmail.com', '$2y$10$XFewYIpcJsvSbiMIapw/HOpsqHfpgFQUvzVcw5LjC3tl273tQkpC.', 0);
