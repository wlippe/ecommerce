create schema luci;

use luci;

CREATE TABLE modelo (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL
);

CREATE TABLE tamanho (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(50) NOT NULL
);

CREATE TABLE cor (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(50) NOT NULL,
    hex VARCHAR(7) NOT NULL
);

INSERT INTO modelo (nome) VALUES
    ('T-shirt'), ('Oversize');

INSERT INTO tamanho (nome) VALUES
    ('PP'), ('P'), ('M'), ('G'), ('GG');

INSERT INTO cor (nome, hex) VALUES
    ('Preto', '#000000'), ('Branco', '#FFFFFF');
