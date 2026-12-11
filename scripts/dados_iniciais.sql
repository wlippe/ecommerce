-- Dados padrão da loja. Rodar depois de criar_tabelas.sql.

USE luciloja;

INSERT INTO tamanho (nome, ordem) VALUES
    ('PP', 1), ('P', 2), ('M', 3), ('G', 4), ('GG', 5);

INSERT INTO modelagem (nome) VALUES
    ('T-shirt'), ('Oversize');

INSERT INTO categoria (nome, ordem, ativo) VALUES
    ('Básicas', 1, 1), ('Estampadas', 2, 1), ('Esportivas', 3, 1);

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

-- Meios de pagamento do checkout: PIX com confirmação manual, desligado até cadastrar a conta da loja no painel
-- (Pagamentos > Contas bancárias) e ligá-lo com ela; PIX automático (Mercado Pago), desligado até configurar as credenciais
-- MERCADO_PAGO_* no config.php; cartão (Card Payment Brick do Mercado Pago), desligado até configurar o Access Token e a
-- Public Key, com até 12 parcelas de no mínimo R$ 5,00 (juros conforme a conta do Mercado Pago).
-- expiracao em minutos (PIX manual 120; automático 30, o mínimo do Mercado Pago; cartão 60), sem desconto.
INSERT INTO recebimento (tipo, nome, instrucoes, ordem, ativo, id_conta, expiracao, desconto, parcelas, parcela_minima) VALUES
    (1, 'PIX', 'Pague pelo PIX com a chave abaixo e envie o comprovante pelo WhatsApp da loja.', 0, 0, NULL, 120, 0, 1, 0),
    (2, 'PIX automático', 'Pague pelo QR Code ou pelo código PIX copia e cola na página do pedido.', 1, 0, NULL, 30, 0, 1, 0),
    (3, 'Cartão de crédito ou débito', 'Pague com cartão aqui mesmo, no site. Os dados do cartão vão direto para o Mercado Pago.', 2, 0, NULL, 60, 0, 12, 5);

-- Administrador inicial (tipo 0, papel 1 Dono, e-mail já confirmado). Antes de rodar, troque o e-mail e gere o hash da senha com:
-- php -r "echo password_hash('SuaSenhaForte1', PASSWORD_DEFAULT);"
INSERT INTO usuario (nome, email, senha, tipo, papel, verificado_em) VALUES
    ('Administrador', 'admin@exemplo.com.br', 'COLE_AQUI_O_HASH_GERADO', 0, 1, NOW());

-- Páginas institucionais (modelos genéricos em rascunho): o texto é editável em Painel > Personalizar site > Páginas e precisa ser
-- revisado por advogado e contador antes de publicar. Texto puro: linha em branco separa parágrafos e "## " abre um subtítulo.
INSERT INTO pagina (slug, titulo, conteudo, versao) VALUES
    ('termos', 'Termos de uso e compra', 'Rascunho — revisar com advogado e contador antes de publicar.

## 1. Quem somos
Esta loja virtual é operada pelo vendedor identificado no rodapé do site (razão social, CPF ou CNPJ, endereço e contato). Ao comprar, você declara que leu e concorda com estes termos.

## 2. Cadastro e conta
Para comprar é preciso criar uma conta, confirmar o e-mail e informar dados verdadeiros: nome, telefone, CPF e endereço de entrega. Você é responsável por guardar a sua senha e por tudo o que for feito com a sua conta.

## 3. Produtos, preços e estoque
Os preços estão em reais e valem no momento do pedido. As fotos são ilustrativas e as cores podem variar conforme a tela. O estoque é conferido ao finalizar o pedido; se um item acabar antes disso, avisamos você.

## 4. Pedido, pagamento e reserva
O pagamento é feito por PIX, com a chave informada ao fim do pedido. Ao finalizar, os itens ficam reservados por 2 horas. Se o pagamento não for confirmado nesse prazo, o pedido expira e os itens voltam para a venda. A confirmação do pagamento é manual: a loja confere o PIX recebido e você recebe um e-mail quando o pagamento for confirmado.

## 5. Entrega e retirada
O valor e o prazo do frete são calculados pelo CEP e mostrados antes de finalizar. Também é possível retirar o pedido na loja. Mais detalhes na página de entrega.

## 6. Trocas, devoluções e arrependimento
Valem as regras da página de trocas e o direito de arrependimento previsto no Código de Defesa do Consumidor.

## 7. Privacidade
O tratamento dos seus dados pessoais está descrito na política de privacidade.

## 8. Alterações e foro
Estes termos podem ser atualizados. Cada pedido guarda a versão dos termos aceita no momento da compra. Para resolver qualquer dúvida, fica eleito o foro do domicílio do consumidor.', 1),
    ('privacidade', 'Política de privacidade', 'Rascunho — revisar com advogado e contador antes de publicar.

## 1. Quem é o responsável
O controlador dos dados é o vendedor identificado no rodapé do site. Esta política segue a Lei Geral de Proteção de Dados (Lei 13.709/2018, LGPD).

## 2. Quais dados coletamos
Ao criar a conta e comprar, coletamos:
- nome, e-mail, telefone e CPF.
- endereço de entrega (CEP, rua, número, complemento, bairro, cidade e UF), exceto na retirada na loja.
- o histórico dos seus pedidos, com itens, valores, frete e pagamento.
- a senha, guardada apenas de forma criptografada (nunca em texto puro).
- o endereço IP e a data de cada tentativa de entrar na conta.

## 3. Cookies
Usamos só cookies necessários ao funcionamento da loja: o de sessão (mantém você logado e protege contra fraudes), o do carrinho (guarda os itens escolhidos) e, se você marcar "Manter conectado", um cookie que mantém o acesso por até 30 dias. Não usamos cookies de publicidade.

## 4. Para que usamos os dados
Para criar e proteger a sua conta, processar e entregar pedidos, confirmar pagamentos, enviar e-mails sobre o pedido, atender você e cumprir obrigações legais, fiscais e contábeis.

## 5. Compartilhamento
Compartilhamos apenas o necessário: com a transportadora, o nome, o endereço e o telefone para a entrega; com serviços de consulta de CEP, apenas o CEP; e com autoridades, quando a lei exigir. Não vendemos os seus dados.

## 6. Por quanto tempo guardamos
Os dados da conta ficam enquanto ela existir. Os pedidos são guardados pelo prazo exigido pela legislação fiscal e contábil. O registro de tentativas de login (IP e data) é guardado por 180 dias.

## 7. Seus direitos
Você pode pedir a confirmação do tratamento, o acesso, a correção, a anonimização ou a exclusão dos seus dados, a portabilidade e informações sobre o compartilhamento, nos termos da LGPD. Alguns dados não podem ser apagados enquanto a lei exigir a guarda. Para exercer seus direitos, use os canais da página de contato.

## 8. Segurança
Adotamos medidas técnicas para proteger os dados, como senha criptografada, acesso restrito ao painel e conexão segura. Nenhum sistema é totalmente imune a falhas; em caso de incidente relevante, avisaremos os titulares e a autoridade competente.', 1),
    ('trocas', 'Trocas e devoluções', 'Rascunho — revisar com advogado e contador antes de publicar.

## 1. Direito de arrependimento
Em compras feitas pela internet, você pode desistir do pedido em até 7 dias corridos a partir do recebimento do produto, sem precisar explicar o motivo (Código de Defesa do Consumidor, art. 49). Nesse caso, devolvemos o valor pago, inclusive o frete, pelo mesmo meio de pagamento.

## 2. Como pedir
Fale com a loja pelos canais da página de contato, informando o número do pedido. Combinaremos o envio de volta do produto.

## 3. Condições do produto
Para a devolução ou a troca, o produto deve estar sem uso, sem lavagem, com as etiquetas e na embalagem original.

## 4. Produto com defeito
Se o produto chegar com defeito, avise a loja o quanto antes, no prazo previsto no Código de Defesa do Consumidor, para troca, conserto ou devolução do valor.

## 5. Troca de tamanho ou cor
A troca por outro tamanho ou cor depende de estoque. Se não houver o item desejado, devolvemos o valor pago.

## 6. Reembolso
O reembolso é feito pelo mesmo meio de pagamento, depois que a loja receber e conferir o produto devolvido.', 1),
    ('entrega', 'Entrega e retirada', 'Rascunho — revisar com advogado e contador antes de publicar.

## 1. Formas de entrega
Você escolhe, antes de finalizar o pedido, entre receber no seu endereço ou retirar o pedido na loja.

## 2. Frete e prazo
O valor e o prazo do frete são calculados pelo CEP de entrega no carrinho e mostrados antes de finalizar. O prazo conta em dias úteis, a partir da postagem do pedido, que acontece depois da confirmação do pagamento e da separação dos itens.

## 3. Retirada na loja
Na retirada não há frete. Avisamos por e-mail quando o pedido estiver pronto. Leve um documento com foto. O endereço e o horário aparecem na escolha da entrega e no pedido.

## 4. Acompanhamento
Depois da postagem, o código de rastreio aparece no pedido, na área Meus pedidos.

## 5. Endereço e tentativas de entrega
Confira o endereço com atenção. Se a entrega não for possível por endereço incorreto ou ausência do destinatário, podem ser necessários novo envio e novo frete.', 1),
    ('contato', 'Contato', 'Rascunho — revisar com advogado e contador antes de publicar.

## Fale com a gente
Para dúvidas, trocas, devoluções, arrependimento ou pedidos sobre os seus dados pessoais, use os canais abaixo. Informe o número do pedido, se houver.

O atendimento acontece em dias úteis, em horário comercial.', 1);

-- Perguntas frequentes (modelos genéricos): entram desativadas (ativo = 0) porque precisam de revisão antes de ir ao ar; o
-- administrador revisa o texto e liga cada uma em Painel > Loja > Perguntas. Texto puro: linha em branco separa parágrafos.
INSERT INTO pergunta (pergunta, resposta, ordem, ativo) VALUES
    ('Qual é o prazo de entrega?', 'O prazo é calculado pelo CEP no carrinho e mostrado antes de finalizar o pedido. Ele conta em dias úteis a partir da postagem.

Também é possível retirar o pedido na loja, sem frete.', 1, 0),
    ('Posso trocar ou devolver uma camiseta?', 'Sim. Você pode pedir a troca ou a devolução conforme as regras da página de trocas e devoluções.

Se desistir da compra, o direito de arrependimento pode ser exercido em Meus pedidos, dentro do prazo legal.', 2, 0),
    ('Como escolho o tamanho certo?', 'Cada camiseta mostra os tamanhos disponíveis e a modelagem (por exemplo, tradicional ou oversized). Na dúvida, compare com uma camiseta que você já tem e fale com a gente antes de comprar.', 3, 0),
    ('Como pago pelo PIX?', 'Ao finalizar o pedido, você recebe a chave PIX da loja e o valor. Faça o pagamento e envie o comprovante pelo canal informado.

Os itens ficam reservados por 2 horas. Se o pagamento não for confirmado nesse prazo, o pedido expira.', 4, 0),
    ('Como acompanho o meu pedido?', 'Entre na sua conta e abra Meus pedidos. Lá aparecem a situação do pagamento, do envio e, depois da postagem, o código de rastreio. Também avisamos por e-mail.', 5, 0);

-- Home configurável: duas seções iniciais, ativas (o administrador muda título, limite e ordem em Painel > Loja > Home). Sem produto
-- que se encaixe, a seção simplesmente não aparece na loja.
INSERT INTO secao (titulo, tipo, ordem, ativo, limite) VALUES
    ('Novidades', 1, 1, 1, 8),
    ('Ofertas', 2, 2, 1, 8);

-- Funcionalidades liga/desliga (F03): todas ligadas; o Dono desliga em Painel > Loja > Funcionalidades.
INSERT INTO funcionalidade (chave, ativo) VALUES
    ('categorias', 1),
    ('home', 1),
    ('favoritos', 1),
    ('avaliacoes', 1),
    ('pix_manual', 1),
    ('pix_automatico', 1),
    ('cartao', 1),
    ('melhor_envio', 1),
    ('retirada', 1),
    ('etiqueta', 1),
    ('enderecos', 1),
    ('cupons', 1),
    ('trocas', 1),
    ('clientes', 1),
    ('promocoes', 1),
    ('newsletter', 1),
    ('campanhas', 1),
    ('reposicao', 1),
    ('atendimento', 1),
    ('duvidas', 1),
    ('perguntas', 1),
    ('relatorios', 1),
    ('incidentes', 1),
    ('paginas', 1),
    ('whatsapp', 1),
    ('instagram', 1);
