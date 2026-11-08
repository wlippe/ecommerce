-- Dados padrão da loja. Rodar depois de criar_tabelas.sql.

USE luciloja;

INSERT INTO tamanho (nome, ordem) VALUES
    ('PP', 1), ('P', 2), ('M', 3), ('G', 4), ('GG', 5);

INSERT INTO modelagem (nome) VALUES
    ('T-shirt'), ('Oversize');

INSERT INTO cor (nome, hex) VALUES
    ('Preto', '#000000'), ('Branco', '#ffffff');

INSERT INTO banner (etiqueta, titulo, texto, exibir) VALUES
    ('Catálogo', 'Camisetas para todos os dias', 'Modelos essenciais, cores suaves e tamanhos para você escolher com calma.', 1);

INSERT INTO loja (nome, texto_rodape, cor_principal) VALUES ('Incantum', 'Indaial — SC', '#e8620f');

-- Transportadoras desligadas: Melhor Envio (precisa do CEP de origem no painel e do token no config.php) e a retirada na
-- loja (precisa do endereço e do horário).
INSERT INTO transportadora (nome, tipo, ativo, prazo_extra, cep, servicos, descricao) VALUES
    ('Melhor Envio', 1, 0, 1, NULL, NULL, NULL),
    ('Retirada na loja', 3, 0, 1, NULL, NULL, NULL);

-- Administrador inicial (tipo 0, e-mail já confirmado). Antes de rodar, troque o e-mail e gere o hash da senha com:
-- php -r "echo password_hash('SuaSenhaForte1', PASSWORD_DEFAULT);"
INSERT INTO usuario (nome, email, senha, tipo, verificado_em) VALUES
    ('Administrador', 'admin@exemplo.com.br', 'COLE_AQUI_O_HASH_GERADO', 0, NOW());
