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
- `modules/neas-site/` — plugin (v2.8.1), slug `neas-site`; código em `includes/`
  (`lectures.php`, `blocks.php`, `recordings.php`, `import.php`, `stories.php`, `instagram.php`, `redirects.php`):
  - **Stories automáticos** (`stories.php`): caixa "Story no Instagram" no cadastro da palestra (meta `neas_story_image` = ID da
    mídia). WP-Cron a cada 5 min (`neas_story_check`) publica a imagem como story 24h antes do **fim** (início + 1h de duração − 24h; o story some quando a palestra termina) (Graph API: `/{ig}/media`
    com `media_type=STORIES` + `/media_publish`; PNG vira uma cópia JPG). 3 tentativas; depois e-mail para o `admin_email`.
    Metas de controle: `neas_story_status` (published/error), `neas_story_published`, `neas_story_error`, `neas_story_attempts`,
    `neas_story_media`. Coluna "Story" na lista e botão "Publicar story agora". Story já publicado nunca é republicado.
  - **Redirecionamentos** (`redirects.php`, 301): endereços antigos → novos (`/administracao/`, `/paletras-publicas/`,
    `/atendimento-fraterno/`, coordenadorias e `/cem/gem/` → `/nossa-organizacao/#coordenadorias`).
  - Tipo de post `neas_lecture` (REST `wp/v2/lectures`, URL `/palestra/...`; título = tema; metas
    `neas_date` Y-m-d, `neas_time` H:i, `neas_speaker`, `neas_recording_url` = link do reel no Instagram),
    editor clássico com caixa "Dados da palestra",
    colunas no admin. Lista do painel: próximas primeiro (a mais próxima no topo), depois as já realizadas (mais recente
    primeiro, esmaecidas, "· já realizada" na data); clicar em "Data" ordena só por data.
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
- `content/pages/<slug>.html` — cópia do conteúdo (HTML de blocos) das páginas do site, com o slug de cada página.
- `content/old-pages/` — conteúdo das páginas antigas antes do lançamento (45, 57, 62, 69 e a home antiga 14157).
- `docs/post-audit.md` — levantamento dos 271 posts (2010–2018, quase todos registros de aulas do estudo da mediunidade;
  anexos perdidos). `content/posts-archive.json` guarda o texto de todos, para reaproveitar depois.
- `docs/page-audit.md` — levantamento das páginas antigas (remodelar / substituídas / decidir / apagar
  depois do lançamento). A limpeza foi feita em 2026-11-23.
- `build.sh` — gera `dist/<módulo>.zip` (a pasta dentro do zip = slug que o WordPress usa).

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
| 15373 | "Início" — página inicial, slug `inicio` (`content/pages/inicio.html`) |
| 45 | "Nossa história" — `/neas/` (vídeo dos 55 anos + linha do tempo; `neas.html`) |
| 57 | "Auta de Souza" — `/auta-de-souza/` (retrato + texto original) |
| 69 | "Atividades do NEAS" — `/atividades-do-neas/` (cartões por grupo; horários da tabela "Nossas atividades" de 2026-11-20) |
| 62 | "Nossa organização" — `/nossa-organizacao/` (organograma em blocos, Diretoria, coordenadorias por área) |
| 15374 | "Palestras" (no menu: Programação) — `/palestras/` |
| 15400 | "Gravações das palestras" — `/gravacoes/` |
| 15383 | Mídia: retrato de Auta de Souza |
| 15395–15398, 15452–15473 | Palestras cadastradas (tipo `neas_lecture`); as de 24/11 a 31/12/2026 vieram da planilha "GRADE 2026.xlsx" |

- Pix (BR Code validado, CRC ok):
  `00020126430014br.gov.bcb.pix0114097901550001430203Pix5204000053039865802BR5925NUCLEO ESPIRITA AUTA DE S6006RECIFE62290525LucTDucLux5a6ZV8T4koNXgKS63046F4F`

## Pendências
- Token do Instagram ainda com permissões a mais (mensagens, anúncios, comentários): gerar um com **`instagram_basic` +
  `instagram_content_publish`** (a publicação é usada pelos stories automáticos), trocar no `.env` e na tela Palestras → Instagram,
  revogar o antigo.
- Cron de verdade na hospedagem (cPanel → Cron Jobs, a cada 5 min): `wget -q -O - "https://www.neas.org.br/wp-cron.php?doing_wp_cron" >/dev/null 2>&1`.
  Sem ele, o WP-Cron só roda quando alguém visita o site e os stories/sincronização podem atrasar.
- **Loja (WooCommerce) privada desde 2026-11-23**, a pedido do Nilton: produtos "Doações" e "Mensalidade do associado",
  vitrine 12755 (`/mensalidades-e-doacoes/` redireciona para `/#doe`), carrinho 12722, finalizar compra 12745, minha conta 306,
  além dos ingressos do EME 2025, das duplicadas 12678/12679/12687 e das páginas do PagSeguro 12680–12682. Até 2026-10 havia
  doações pelo cartão; hoje só o Pix aparece no site. Política de privacidade 12683 (modelo em inglês) também privada.
- Ideias para depois do lançamento: "Materiais de estudo" (central de downloads organizada por tipo de estudo, reaproveitando o
  vídeos do Curso de Passe 2019, que estão no canal do YouTube do NEAS); política de privacidade (LGPD) — o Nilton não quer agora;
  eventos da casa num carrossel junto da próxima palestra (tipo "Eventos" com arte, datas de divulgação/evento, link de inscrição;
  proposta aceita, fica para 2027).
- Receber do Nilton: estatuto e regimentos internos em PDF (os de 2017/2018 sumiram do servidor) para a página Nossa organização; QR code do Pix (seção Doações), foto dos trabalhadores (seção "Nossa história"),
  fotos melhores da história (as da pág. 45 foram recortadas dos slides do vídeo dos 40 anos, baixa resolução),
  prints do site da FEB (febnet.org.br) como inspiração.
- Após mudanças no tema/plugin: `./build.sh` e o Nilton envia o zip em Plugins/Temas → Adicionar novo →
  Enviar → "Substituir o atual pelo enviado".

## Lançamento e limpeza (2026-11-23)
- Lançado: tema `neas-theme` ativado, conteúdo novo nas páginas originais (45, 57, 62 com slug novo, 69), "Início" como página
  inicial, Programação e Gravações publicadas, redirecionamentos dos endereços antigos (`redirects.php`).
- Limpeza (lixeira do WordPress; backups do Nilton antes e depois do lançamento): as 4 cópias "(nova versão)", as homes antigas,
  páginas e portfólio de demonstração do BuildPress, avisos antigos, coordenadorias, Atendimento Fraterno, Palestras Públicas,
  Curso de Passe 2019, CEM/GEM e ciclos, e os 271 posts (texto em `content/posts-archive.json`).
- Plugins do tema antigo excluídos pelo Nilton (SiteOrigin, widgets, Portfolio, Breadcrumb NavXT, List category posts, Master
  Slider, ACF Repeater, Mailchimp). Ficam: Akismet, Backuply, GoSMTP, Loginizer, Yoast, Enhanced Media Library, FileOrganizer,
  WooCommerce + Mercado Pago (loja privada) e **WP Staging, que o Nilton usa para backup** (não remover). PagSeguro está
  inativo, ainda instalado.
- Falta (Nilton): apagar o tema BuildPress (Twenty Twenty-Four fica como reserva); esvaziar a lixeira depois de 30 dias.
- Segurança: novo token do Instagram só com `instagram_basic` + `instagram_content_publish`; revogar a senha de aplicativo exposta; PHP 7.4 → atual.
