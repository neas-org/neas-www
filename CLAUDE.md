# Contexto do projeto — novo site do NEAS

Redesenho do site do Núcleo Espírita Auta de Souza (https://www.neas.org.br), **mantendo WordPress**
para que voluntários continuem publicando conteúdo. O responsável (Nilton) é iniciante em WordPress:
explique passo a passo, em português, sem jargão.

## Regras de trabalho
- **O site novo foi lançado em 2026-11-23** (tema `neas-theme` ativo, páginas novas públicas). Agora tudo é
  público: pergunte antes de alterar qualquer conteúdo do site.
- **O WordPress é a fonte da verdade dos textos.** O Nilton edita as páginas no painel. Antes de
  qualquer mudança numa página, baixe o conteúdo atual do site (`context=edit`, campo `content.raw`),
  atualize `content/pages/`, faça commit, e só então altere o trecho pedido. Nunca regenere a página
  inteira a partir dos padrões do tema — isso apaga as edições dele.
- Senhas nunca no chat nem no repositório.
- **Tudo que uma pessoa vê ou mexe fica em português**: menus do painel, rótulos, campos de formulário,
  nomes e configurações dos blocos, nomes de cores/fontes/padrões/modelos no editor, mensagens, URLs e
  âncoras. Inglês só nos identificadores internos do código (chaves, slugs técnicos, classes, funções).

## Estrutura
Organização inspirada no liferay-portal (`modules/<nome>`). Código (nomes, classes, comentários) em
inglês; textos que visitantes e voluntários veem continuam em português, assim como URLs, slugs de
páginas e âncoras (`#palestras`, `#doe`…).

- `modules/neas-theme/` — tema de blocos (theme.json v3), slug `neas-theme`. Padrões em `patterns/*.php`
  (slugs `neas/<arquivo>`), partes `parts/header.html` (→ `neas/header`) e `parts/footer.html`
  (→ `neas/footer`), modelo personalizado `full-width` (página sem faixa de título). Fontes locais
  (Poppins, Nunito Sans, Lora itálico). Classes CSS com prefixo `neas-`.
  - Cores (slugs): `blue` #0B6CA8 (principal), `blue-dark` #0A4A75, `purple` #3A3D78 (destaque),
    `ink` #1F2340, `yellow` #F6C324 (botão Pix), `light` #EEF5FB, `cream` #FFF7DC.
  - Ordem da página inicial (`patterns/home-page.php`): hero, opening-hours, upcoming-lectures
    (com link "Assistir às gravações"), activities, evangelization, donations, history, visit.
    O vídeo dos 55 anos (YouTube fUZSHs-TJAk) não ficou bom na home: fica em destaque na página de história. O padrão `instagram` saiu da home (o Nilton
    prefere mostrar as gravações de palestras numa página própria).
  - Cabeçalho das páginas internas (modelos page/single/archive/index/search): trilha `neas/breadcrumb` + título,
    sem faixa colorida (`.neas-page-header`). As páginas não terminam com links de navegação ("→");
    a navegação fica na trilha e no menu do topo.
  - Menu do topo (`patterns/header.php`): A Casa ▸ (Nossa história, Auta de Souza, Nossa organização) · Atividades ·
    Palestras ▸ (Programação `/palestras/`, Gravações `/gravacoes/`) · Evangelização (`/#evangelizacao`) · Contato (`/#visite`) · botão Doe com Pix.
    Menu e rodapé usam os endereços finais (`/neas/`, `/auta-de-souza/`, `/atividades-do-neas/`, `/nossa-organizacao/`).
  - `patterns/auta-de-souza.php` existe mas não é usado na home (o Nilton preferiu a seção "Nossa história").
- `modules/neas-site/` — plugin (v2.6.1), slug `neas-site`; código em `includes/`
  (`lectures.php`, `blocks.php`, `recordings.php`, `import.php`, `instagram.php`, `preview.php`, `redirects.php`):
  - **Redirecionamentos** (`redirects.php`, 301): endereços antigos → novos (`/administracao/`, `/paletras-publicas/`,
    `/atendimento-fraterno/`, coordenadorias e `/cem/gem/` → `/nossa-organizacao/#coordenadorias`).
  - Tipo de post `neas_lecture` (REST `wp/v2/lectures`, URL `/palestra/...`; título = tema; metas
    `neas_date` Y-m-d, `neas_time` H:i, `neas_speaker`, `neas_recording_url` = link do reel no Instagram),
    editor clássico com caixa "Dados da palestra",
    colunas no admin.
  - **Importar planilha** (`import.php`, Palestras → Importar planilha): lê o .xlsx da grade anual (abas "Nov26", "Dez26"…;
    só o primeiro bloco de colunas "DT / HR" · "EXPOSITORES" · "TÍTULO"; instituição na linha de baixo vira "Nome (FEP)"),
    .csv ou linhas coladas; prévia editável; mesma data+horário atualiza em vez de duplicar. Sem dependências (ZipArchive + DOM).
    Abas de semanas especiais ("SemanaKardec"…) podem ter data "04.10" e não dizer o ano: usa o ano atual.
  - Blocos dinâmicos (ServerSideRender, sem build): `neas/next-lecture`, `neas/upcoming-lectures {count}`,
    `neas/lecture-schedule`, `neas/past-lectures {count}` (palestras passadas com gravação, embed do
    Instagram), `neas/pix {key, display, qr}`, `neas/map {address}`, `neas/breadcrumb` (trilha "Início › página", usada nos modelos do tema). Sem shortcodes.
  - **Gravações** (`recordings.php`): busca os reels de @neautadesouza 1x/dia às 22h30 (WP-Cron) pela Graph API
    (`graph.facebook.com/v25.0`, token de usuário do sistema do portfólio "NEAS", conta IG
    17841439278400653) e guarda em opções do WP (`neas_instagram_*`; token só no banco; lista em JSON só-ASCII porque o banco é utf8 e recusa emoji). Associação:
    link manual da palestra > legenda "realizada no dia DD/MM/AAAA" > primeiro reel até 36h após o
    início da palestra; reels não associados aparecem se a legenda tiver "por X sob a luz do tema Y".
    Tela Palestras → Instagram (colar chave, buscar agora, esconder vídeos). Player = embed do Instagram.
  - Fallback de `[instagram-feed]`: não mostra nada a visitantes enquanto o Smash Balloon não estiver instalado.
  - **Modo prévia**: `?neas_preview=1` (cookie `neas_preview`) — para usuários logados com `edit_pages`,
    troca o tema para `neas-theme`, usa a página `inicio` como página inicial e remove o prefixo "Privado:".
    Visitantes não são afetados. `?neas_preview=0` sai. Na prévia, links para os endereços finais abrem as versões
    "-nova" (`neas_preview_link_map()` em `preview.php`; inclua ali cada página nova). Há botão na barra de admin
    ("Ver o site com o tema novo" / "Sair da prévia").
- `content/pages/<slug>.html` — cópia do conteúdo (HTML de blocos) das páginas novas, exportada do site.
- `docs/post-audit.md` — levantamento dos 271 posts (2010–2018, quase todos registros de aulas do estudo da mediunidade;
  anexos perdidos). `content/posts-archive.json` guarda o texto de todos, para reaproveitar depois.
- `docs/page-audit.md` — levantamento das páginas antigas (remodelar / substituídas / decidir / apagar
  depois do lançamento). Nada é apagado antes do lançamento.
- `build.sh` — gera `dist/<módulo>.zip` (a pasta dentro do zip = slug que o WordPress usa).
- `tools/migrate-names.py` — migração única dos nomes antigos (português) para os novos; apagar após o lançamento.

## Site em produção
- WordPress 6.7.1, PHP 7.4.33 (LiteSpeed), pt_BR, fuso America/Recife. Tema antigo: BuildPress + SiteOrigin.
  Plugins: WooCommerce + Mercado Pago, Yoast, Akismet, Loginizer, Backuply, GoSMTP.
- API REST: use `https://www.neas.org.br/?rest_route=/wp/v2/...` com autenticação básica por
  **senha de aplicativo** (usuário "Nilton Vieira", administrador), lida de `.env` na raiz
  (`NEAS_WP_USER`, `NEAS_WP_APP_PASSWORD`, `NEAS_IG_TOKEN`; está no `.gitignore` — **nunca commitar**;
  modelo em `.env.example`). O mod_security devolve 406 sem um User-Agent de navegador:
  `curl -A "Mozilla/5.0 (X11; Linux x86_64) NEAS-site-setup" -H "Accept: application/json"`.
- Não envie `template` ao atualizar páginas via REST enquanto o tema não estiver ativo (é rejeitado).

### IDs importantes
| ID | O quê |
|---|---|
| 15373 | "Início (novo)" — privada, slug `inicio` (`content/pages/inicio.html`) |
| 15374 | "Palestras" — privada, slug `palestras` |
| 15400 | "Gravações das palestras" — privada, slug `gravacoes` (antes `palestras-anteriores`, nunca foi pública) |
| 15405 | "Nossa história (nova versão)" — privada, slug `neas-nova` (vídeo 55 anos + linha do tempo com o texto original da pág. 45) |
| 15418 | "Atividades do NEAS (nova versão)" — privada, slug `atividades-do-neas-nova` (cartões por grupo; horários conforme a tabela "Nossas atividades" de 2026-11-20) |
| 15432 | "Nossa organização (nova versão)" — privada, slug `nossa-organizacao-nova` (pág. 62 + coordenadorias: organograma em blocos, Diretoria, 12 coordenadorias por área; nomes de 2017, o Nilton atualiza) |
| 45 | Página antiga "NEAS" (`/neas/`, pública; 6 fotos de 2017 quebradas) |
| 15384 | "Auta de Souza (nova versão)" — privada, slug `auta-de-souza-nova` (retrato + texto original da pág. 57) |
| 15383 | Mídia: retrato de Auta de Souza |
| 57 | Página antiga "Auta de Souza" (pública; foto de 2017 quebrada) |
| 14157 | Página inicial antiga "01 - Início" |
| 15395–15398 | Palestras cadastradas (tipo `neas_lecture`; export em `content/lectures.json`) |
| 15452–15473 | Palestras de 24/11 a 31/12/2026, importadas da planilha "GRADE 2026.xlsx" em 2026-11-23 |
| 15377–15380 | Palestras antigas (tipo `palestra`), na lixeira |

- Pix (BR Code validado, CRC ok):
  `00020126430014br.gov.bcb.pix0114097901550001430203Pix5204000053039865802BR5925NUCLEO ESPIRITA AUTA DE S6006RECIFE62290525LucTDucLux5a6ZV8T4koNXgKS63046F4F`

## Pendências
- Token do Instagram ainda com permissões a mais (publicar, mensagens, anúncios): gerar um só com
  `instagram_basic`, trocar no `.env` e na tela Palestras → Instagram, revogar o antigo.
- **Loja (WooCommerce) privada desde 2026-11-23**, a pedido do Nilton: produtos "Doações" e "Mensalidade do associado",
  vitrine 12755 (`/mensalidades-e-doacoes/` redireciona para `/#doe`), carrinho 12722, finalizar compra 12745, minha conta 306,
  além dos ingressos do EME 2025, das duplicadas 12678/12679/12687 e das páginas do PagSeguro 12680–12682. Até 2026-10 havia
  doações pelo cartão; hoje só o Pix aparece no site. Política de privacidade 12683 (modelo em inglês) também privada.
- Ideias para depois do lançamento: "Materiais de estudo" (central de downloads organizada por tipo de estudo, reaproveitando o
  Curso de Passe 2019 e os ciclos do GEM); política de privacidade (LGPD) — o Nilton não quer agora.
- Receber do Nilton: estatuto e regimentos internos em PDF (os de 2017/2018 sumiram do servidor) para a página Nossa organização; QR code do Pix (seção Doações), foto dos trabalhadores (seção "Nossa história"),
  fotos melhores da história (as da pág. 15405 foram recortadas dos slides do vídeo dos 40 anos, baixa resolução),
  prints do site da FEB (febnet.org.br) como inspiração.
- Após mudanças no tema/plugin: `./build.sh` e o Nilton envia o zip em Plugins/Temas → Adicionar novo →
  Enviar → "Substituir o atual pelo enviado".
- **Migração para os nomes em inglês (v2.0.0)** — aplicada em 2026-11-18: plugin `neas-site` ativo
  (o `neas-funcionalidades` foi apagado), tema `neas-theme` instalado e inativo, páginas e palestras
  atualizadas. Falta: o Nilton validar a prévia; depois apagar o tema antigo `neas` (mantido por
  segurança) e `tools/migrate-names.py`.

## Lançamento (2026-11-23)
Feito: backup (Nilton), tema `neas-theme` ativado (Nilton), SiteOrigin Page Builder desativado, conteúdo passado para as
páginas originais (15405 → 45 "Nossa história", 15384 → 57, 15418 → 69, 15432 → 62 "Nossa organização" com slug
`nossa-organizacao`), 15373 publicada como "Início" e definida como página inicial, 15374 e 15400 publicadas.
Cópia do conteúdo antigo das páginas 45, 57, 62, 69 e 14157 em `content/old-pages/`.

**Desde o lançamento, as páginas de verdade são 45, 57, 62 e 69** (as cópias 15384, 15405, 15418 e 15432 continuam
privadas até a limpeza; `content/pages/<slug>-nova.html` corresponde a elas). Antes de editar, baixe da página de verdade.

Falta:
1. O Nilton enviar o plugin v2.6.0 (redirecionamentos).
2. Limpeza (nada foi apagado ainda): cópias "-nova", página inicial antiga 14157, demonstrações do BuildPress (páginas e
   posts), itens do levantamento marcados para sair; desinstalar BuildPress, SiteOrigin e SiteOrigin Widgets Bundle;
   apagar `/grissom/` (WP Staging) e `tools/migrate-names.py`; o modo prévia (`preview.php`) pode sair.
3. Segurança: novo token do Instagram só com `instagram_basic`; revogar a senha de aplicativo exposta; PHP 7.4 → atual.

## Checklist do lançamento (original)
1. Backup (Backuply).
2. Ativar o tema `neas-theme`.
3. Publicar 15373 (renomear para "Início") e definir como página inicial; publicar 15374.
4. Passar o conteúdo de 15384 → 57, 15405 → 45, 15418 → 69 e 15432 → 62 (Administração; decidir se o endereço vira `/nossa-organizacao/`); apagar 15384, 15405, 15418 e 15432.
   A 62 passa a ter o slug `nossa-organizacao` (o menu já aponta para lá); redirecionar `/administracao/` (o WordPress não redireciona slug antigo de página).
   Redirecionar `/atendimento-fraterno/` → `/atividades-do-neas/#atendimento` e as páginas das coordenadorias (`/ccg/`, `/ceme/`, `/cesde/`, `/cecj/`, `/ced/`, `/cae-2/`, `/caps/`, `/ctg/`, `/cpt/`, `/cem/`, `/cem/gem/`) para `#coordenadorias`.
5. Redirecionar `/paletras-publicas/` → `/palestras/`.
6. Instalar e conectar Smash Balloon Instagram Feed (@neautadesouza) e trocar o shortcode pelo bloco.
7. Desativar BuildPress e SiteOrigin. O WooCommerce fica (doações).
8. Apagar a cópia do WP Staging em `/grissom/`.
9. Sugerir atualizar o PHP (7.4 está sem suporte).
10. Opcional: revogar a senha de aplicativo usada no desenvolvimento.
