# Krayin v2.2.8 | Perfis de Instagram

O Dockerfile continua fixado em `ed6deeb` e aplica os três patches originais antes de `instagram-profile.patch`. O start existente executa as migrações. Nenhum contato é criado durante build, deploy ou startup.

## Validação em instância de teste antes do lote

1. Faça backup e use um ambiente de teste com os dados do piloto. Confirme o serviço e o banco que receberão a publicação. Publique a partir desta pasta usando o fluxo Railway já configurado, sem incluir dados do piloto no contexto do Docker.
2. Dentro do contêiner do Krayin, coloque o manifesto piloto por canal privado e execute `php artisan pescalead:instagram /caminho/privado/piloto.json`. Sem `--apply`, a ação só verifica e apresenta o que faria.
3. Execute `php artisan pescalead:instagram /caminho/privado/piloto.json --apply` duas vezes. Compare os IDs: os contatos já vinculados devem ficar `mantido`, e a segunda execução não deve criar nenhum. Confira no Kanban e no contato o `@`, telefone e e-mail vazios, e compare títulos, etapas, vínculos originais e totais. Se houver vínculo de outra pessoa ou ambiguidade, o comando cancela aquele lote inteiro. Não avance aos 700 sem este teste.
4. O manifesto usa `lead_id` do Krayin, `source_id` do painel e `handle`. O campo opcional `photo` é `{ "handle": "usuario", "url": "https://..." }` e só deve existir depois de confirmar a imagem do perfil exato em fonte autorizada. O validador exige o mesmo @ e URL HTTPS de CDN esperada; isso não confirma sozinho autoria ou atualidade da imagem. Sem foto confirmada, ou se a URL expirar, fica o avatar de inicial. Nenhuma foto foi inventada ou incluída no manifesto.

O comando não chama interfaces de mensagem nem altera títulos, etapas, datas ou vínculos já preenchidos. O piloto entregue separadamente cobre o contato já ligado e dois cards ainda sem contato.
