<?php
// htdocs/includes/topo.php
// Cabeçalho global + menu lateral mobile + fundo estrelado Kosmos.
// Opcional: defina $tituloPagina = 'Meu título'; antes de incluir este arquivo.
// Opcional: defina $ocultarTopo = true; para telas sem barra de navegação (ex.: login/recuperar senha).

require_once __DIR__ . '/sessao.php';
require_once __DIR__ . '/util.php';

$tituloPagina = $tituloPagina ?? $titulo ?? 'Kosmos';
$usuarioMenu  = function_exists('usuarioAtual') ? usuarioAtual() : null;
$nivelMenu    = $usuarioMenu ? nivelPerfil($usuarioMenu['perfil']) : 0;
$paginaAtual  = basename($_SERVER['SCRIPT_NAME'] ?? '');
$exibirNav    = empty($ocultarTopo);

// Contadores de pendências para badges no topo e no menu lateral
$qtdEscalasPendentes = 0;
$qtdTrocasPendentes  = 0;

if ($exibirNav && $usuarioMenu && isset($pdo) && $pdo instanceof PDO) {
    try {
        $uidMenu = (int) $usuarioMenu['id'];

        // 1) Escalas futuras aguardando confirmação do voluntário
        $stmtEsc = $pdo->prepare(
            "SELECT COUNT(*)
               FROM escalas es
               JOIN eventos ev ON ev.id = es.evento_id
              WHERE es.usuario_id = ?
                AND es.status = 'ENVIADA'
                AND TIMESTAMP(ev.data, ev.hora_fim) >= NOW()"
        );
        $stmtEsc->execute([$uidMenu]);
        $qtdEscalasPendentes = (int) $stmtEsc->fetchColumn();

        // 2) Pedidos de troca recebidos aguardando resposta do voluntário
        $stmtTr = $pdo->prepare(
            "SELECT COUNT(*)
               FROM trocas t
               JOIN escalas es ON es.id = t.escala_id
               JOIN eventos ev ON ev.id = es.evento_id
              WHERE t.destinatario_id = ?
                AND t.status = 'PENDENTE'
                AND (t.validade IS NULL OR t.validade > NOW())
                AND TIMESTAMP(ev.data, ev.hora_inicio) > NOW()"
        );
        $stmtTr->execute([$uidMenu]);
        $qtdTrocasPendentes = (int) $stmtTr->fetchColumn();

        // 3) Para líderes/admins: soma trocas aguardando aprovação do líder no seu escopo
        $perfilMenu = $usuarioMenu['perfil'] ?? '';
        if ($perfilMenu === 'ADMIN_GERAL') {
            $stmtLider = $pdo->query(
                "SELECT COUNT(*)
                   FROM trocas t
                   JOIN escalas es ON es.id = t.escala_id
                   JOIN eventos ev ON ev.id = es.evento_id
                  WHERE t.status = 'AGUARDANDO_LIDER'
                    AND TIMESTAMP(ev.data, ev.hora_inicio) > NOW()"
            );
            $qtdTrocasPendentes += (int) $stmtLider->fetchColumn();
        } elseif ($perfilMenu === 'ADMIN_IGREJA' && !empty($usuarioMenu['igreja_id'])) {
            $stmtLider = $pdo->prepare(
                "SELECT COUNT(*)
                   FROM trocas t
                   JOIN escalas es ON es.id = t.escala_id
                   JOIN eventos ev ON ev.id = es.evento_id
                  WHERE t.status = 'AGUARDANDO_LIDER'
                    AND ev.igreja_id = ?
                    AND TIMESTAMP(ev.data, ev.hora_inicio) > NOW()"
            );
            $stmtLider->execute([(int) $usuarioMenu['igreja_id']]);
            $qtdTrocasPendentes += (int) $stmtLider->fetchColumn();
        } elseif ($perfilMenu === 'LIDER') {
            $stmtLider = $pdo->prepare(
                "SELECT COUNT(*)
                   FROM trocas t
                   JOIN escalas es ON es.id = t.escala_id
                   JOIN eventos ev ON ev.id = es.evento_id
                   JOIN departamento_usuario du
                     ON du.departamento_id = es.departamento_id
                    AND du.usuario_id = ?
                    AND du.e_lider = 1
                  WHERE t.status = 'AGUARDANDO_LIDER'
                    AND TIMESTAMP(ev.data, ev.hora_inicio) > NOW()"
            );
            $stmtLider->execute([$uidMenu]);
            $qtdTrocasPendentes += (int) $stmtLider->fetchColumn();
        }
    } catch (Throwable $e) {
        $qtdEscalasPendentes = 0;
        $qtdTrocasPendentes  = 0;
    }
}

$totalPendenciasMenu = $qtdEscalasPendentes + $qtdTrocasPendentes;

// Detecta automaticamente a imagem fundoestrelado (jpg, jpeg, png ou webp) e o caminho web correto
$bgFundoUrl = '/img/fundoestrelado.jpg';
$pastaImg   = dirname(__DIR__) . '/img';
if (is_dir($pastaImg)) {
    $docRoot   = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    $pastaNorm = str_replace('\\', '/', realpath($pastaImg) ?: $pastaImg);
    $prefixo   = ($docRoot !== '' && str_starts_with($pastaNorm, $docRoot))
        ? substr($pastaNorm, strlen($docRoot)) . '/'
        : '/img/';

    foreach (scandir($pastaImg) as $arq) {
        if (preg_match('/^fundo[-_]?estrelado\.(jpg|jpeg|png|webp|gif)$/i', $arq)) {
            $bgFundoUrl = $prefixo . $arq;
            break;
        }
    }
}

// Helper da logo vetorial Kosmos em alta definição
$renderLogoKosmos = static function (string $classe = 'logo-kosmos-svg'): string {
    return '<svg class="' . $classe . '" viewBox="0 0 200 200" xmlns="http://www.w3.org/2000/svg" role="img" aria-hidden="true">'
         . '<circle cx="100" cy="34" r="24" fill="#d8dee6"/>'
         . '<circle cx="100" cy="166" r="24" fill="#d8dee6"/>'
         . '<circle cx="34" cy="100" r="24" fill="#d8dee6"/>'
         . '<circle cx="166" cy="100" r="24" fill="#d8dee6"/>'
         . '<path d="M 68 68 L 36 68 A 32 32 0 0 1 68 36 Z" fill="#d8dee6"/>'
         . '<path d="M 132 68 L 132 36 A 32 32 0 0 1 164 68 Z" fill="#d8dee6"/>'
         . '<path d="M 132 132 L 164 132 A 32 32 0 0 1 132 164 Z" fill="#d8dee6"/>'
         . '<path d="M 68 132 L 68 164 A 32 32 0 0 1 36 132 Z" fill="#d8dee6"/>'
         . '<text x="100" y="96" text-anchor="middle" fill="#ffffff" font-family="\'Arial Narrow\', \'Roboto Condensed\', \'Segoe UI\', Arial, sans-serif" font-weight="900" font-size="27" letter-spacing="0.5">KOS</text>'
         . '<text x="100" y="122" text-anchor="middle" fill="#ffffff" font-family="\'Arial Narrow\', \'Roboto Condensed\', \'Segoe UI\', Arial, sans-serif" font-weight="900" font-size="27" letter-spacing="0.5">MOS</text>'
         . '</svg>';
};
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="referrer" content="no-referrer">
    <title><?= e($tituloPagina) ?> | Kosmos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="#090d16">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">

    <?php if ($usuarioMenu): ?>
    <script>
        window.KOSMOS = {
            usuario_id: <?= (int) $usuarioMenu['id'] ?>
        };
    </script>
    <?php endif; ?>

    <style>
        /* Transição suave nativa entre páginas */
        @view-transition {
            navigation: auto;
        }

        html {
            height: 100%;
            margin: 0;
            padding: 0;
        }

        body {
            margin: 0;
            padding: 0;
            width: 100%;
            min-height: 100vh !important;
            min-height: 100dvh !important;
            display: flex;
            flex-direction: column;
            background-color: #090d16 !important;
            overflow-x: clip;
            touch-action: pan-y;
            -webkit-overflow-scrolling: touch;
        }

        /* Camada 0: papel de parede estrelado fixo sempre atrás de tudo */
        .fundo-estrelado {
            position: fixed;
            top: -60px;
            left: 0;
            right: 0;
            bottom: -60px;
            z-index: 0 !important;
            background-color: #090d16;
            background-image: linear-gradient(160deg, rgba(9, 13, 22, 0.52) 0%, rgba(13, 27, 48, 0.62) 100%), url('<?= e($bgFundoUrl) ?>');
            background-position: center center;
            background-size: cover;
            background-repeat: no-repeat;
            pointer-events: none;
        }

        /* Camada 1: estrelas cintilantes e 12 estrelas cadentes à frente do papel de parede */
        .ceu-animado {
            position: fixed;
            inset: 0;
            z-index: 1 !important;
            pointer-events: none;
            overflow: hidden;
        }

        .estrelas-brilho {
            position: absolute;
            inset: -24px;
            background-image:
                radial-gradient(1.5px 1.5px at 14% 18%, rgba(255, 255, 255, 0.9), transparent),
                radial-gradient(2px 2px at 84% 16%, rgba(147, 197, 253, 0.9), transparent),
                radial-gradient(1.5px 1.5px at 76% 78%, rgba(253, 230, 138, 0.85), transparent),
                radial-gradient(2px 2px at 20% 84%, rgba(255, 255, 255, 0.8), transparent),
                radial-gradient(1.5px 1.5px at 52% 9%, rgba(255, 255, 255, 0.95), transparent),
                radial-gradient(1px 1px at 91% 46%, rgba(186, 230, 253, 0.85), transparent);
            animation: pulsarEstrelas 4s ease-in-out infinite alternate;
            will-change: transform, opacity;
        }

        @keyframes pulsarEstrelas {
            0% { opacity: 0.45; }
            100% { opacity: 1; }
        }

        .estrela-cadente {
            position: absolute;
            top: 8%;
            left: 82%;
            width: 130px;
            height: 2px;
            background: linear-gradient(90deg, rgba(255, 255, 255, 0.98), rgba(147, 197, 253, 0.45), transparent);
            border-radius: 999px;
            filter: drop-shadow(0 0 6px rgba(147, 197, 253, 0.95));
            opacity: 0;
            transform: rotate(-35deg);
            animation: meteoro 6.5s linear infinite;
        }

        .estrela-cadente:nth-child(3)  { top: 22%; left: 96%; width: 95px;  animation-delay: 1.4s; animation-duration: 7.2s; }
        .estrela-cadente:nth-child(4)  { top: 4%;  left: 55%; width: 115px; animation-delay: 2.7s; animation-duration: 7.8s; }
        .estrela-cadente:nth-child(5)  { top: 14%; left: 38%; width: 100px; animation-delay: 0.8s; animation-duration: 6.4s; }
        .estrela-cadente:nth-child(6)  { top: 32%; left: 88%; width: 120px; animation-delay: 3.5s; animation-duration: 7.0s; }
        .estrela-cadente:nth-child(7)  { top: 2%;  left: 72%; width: 90px;  animation-delay: 4.3s; animation-duration: 6.1s; }
        .estrela-cadente:nth-child(8)  { top: 42%; left: 94%; width: 105px; animation-delay: 5.1s; animation-duration: 8.1s; }
        .estrela-cadente:nth-child(9)  { top: 10%; left: 24%; width: 95px;  animation-delay: 1.9s; animation-duration: 6.7s; }
        .estrela-cadente:nth-child(10) { top: 27%; left: 64%; width: 110px; animation-delay: 3.9s; animation-duration: 7.4s; }
        .estrela-cadente:nth-child(11) { top: 6%;  left: 91%; width: 125px; animation-delay: 5.8s; animation-duration: 6.9s; }
        .estrela-cadente:nth-child(12) { top: 36%; left: 48%; width: 85px;  animation-delay: 6.4s; animation-duration: 7.6s; }
        .estrela-cadente:nth-child(13) { top: 18%; left: 76%; width: 100px; animation-delay: 7.2s; animation-duration: 6.3s; }

        @keyframes meteoro {
            0%   { opacity: 0; transform: translate3d(0, 0, 0) rotate(-35deg); }
            6%   { opacity: 1; }
            20%  { opacity: 0; transform: translate3d(-520px, 360px, 0) rotate(-35deg); }
            100% { opacity: 0; transform: translate3d(-520px, 360px, 0) rotate(-35deg); }
        }

        /* =========================================================
           NAVEGAÇÃO DESKTOP (>= 992px)
           ========================================================= */
        .navbar-kosmos {
            position: relative;
            z-index: 1030;
            flex-shrink: 0;
            background: rgba(9, 13, 22, 0.88) !important;
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.14);
            box-shadow: 0 4px 18px rgba(0, 0, 0, 0.32);
        }

        .navbar-kosmos .navbar-brand {
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
            font-weight: 700;
            letter-spacing: 0.02em;
            color: #ffffff !important;
        }

        .marca-logo-box {
            width: 34px;
            height: 34px;
            border-radius: 9px;
            background: #000000;
            border: 1px solid rgba(255, 255, 255, 0.18);
            padding: 3px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .logo-kosmos-svg {
            width: 100%;
            height: 100%;
            display: block;
        }

        .navbar-kosmos .nav-link {
            display: inline-flex;
            align-items: center;
            gap: 0.38rem;
            white-space: nowrap;
            font-size: 0.92rem;
            color: rgba(255, 255, 255, 0.84) !important;
            border-radius: 0.55rem;
            padding: 0.42rem 0.62rem;
            transition: color 0.18s ease, background-color 0.18s ease, box-shadow 0.18s ease, transform 0.12s ease;
        }

        .navbar-kosmos .nav-link:hover,
        .navbar-kosmos .nav-link:focus-visible {
            color: #ffffff !important;
            background-color: rgba(59, 130, 246, 0.22);
            box-shadow: inset 0 0 0 1px rgba(147, 197, 253, 0.28);
        }

        .navbar-kosmos .nav-link:active {
            transform: scale(0.98);
        }

        .navbar-kosmos .nav-link.active {
            color: #ffffff !important;
            font-weight: 600;
            background-color: rgba(13, 110, 253, 0.36);
            box-shadow: inset 0 0 0 1px rgba(96, 165, 250, 0.48);
        }

        /* Badge contador no topo */
        .badge-pendencia-nav {
            font-size: 0.68rem;
            font-weight: 700;
            line-height: 1;
            padding: 0.24rem 0.46rem;
            border-radius: 999px;
        }

        /* =========================================================
           TOPO MOBILE + MENU LATERAL DIREITO (< 992px)
           ========================================================= */
        .app-topbar-mobile {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1030;
            padding-top: env(safe-area-inset-top, 0px);
            background: rgba(9, 13, 22, 0.88);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.12);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.35);
            transition: transform 0.28s cubic-bezier(0.22, 1, 0.36, 1);
            will-change: transform;
        }

        /* Esconde suavemente ao rolar para baixo */
        .app-topbar-mobile.topbar-oculta {
            transform: translateY(-105%);
        }

        .app-topbar-inner {
            height: 58px;
            padding: 0 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .app-topbar-marca {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
            text-decoration: none;
        }

        .app-topbar-logo {
            width: 38px;
            height: 38px;
            border-radius: 11px;
            background: #000000;
            border: 1px solid rgba(255, 255, 255, 0.2);
            padding: 3px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.45);
        }

        .app-topbar-textos {
            display: flex;
            flex-direction: column;
            min-width: 0;
            line-height: 1.15;
        }

        .app-topbar-sub {
            font-size: 0.65rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #60a5fa;
        }

        .app-topbar-titulo {
            font-size: 0.98rem;
            font-weight: 700;
            color: #ffffff;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .btn-topbar-menu {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 7px 12px;
            border-radius: 999px;
            border: 1px solid rgba(255, 255, 255, 0.16);
            background: rgba(255, 255, 255, 0.08);
            color: #f8fafc;
            font-size: 0.8rem;
            font-weight: 600;
            flex-shrink: 0;
            -webkit-tap-highlight-color: transparent;
            transition: background-color 0.18s ease, border-color 0.18s ease, transform 0.15s ease;
        }

        .btn-topbar-menu:hover {
            background: rgba(59, 130, 246, 0.24);
            border-color: rgba(147, 197, 253, 0.35);
            color: #ffffff;
        }

        .btn-topbar-menu:active {
            transform: scale(0.96);
            background: rgba(59, 130, 246, 0.32);
        }

        /* Gaveta Lateral Direita (Offcanvas) */
        .offcanvas-kosmos {
            background: rgba(11, 17, 30, 0.97) !important;
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            border-left: 1px solid rgba(255, 255, 255, 0.14) !important;
            color: #f8fafc !important;
            max-width: 84vw;
            padding-top: env(safe-area-inset-top, 0px);
            padding-bottom: env(safe-area-inset-bottom, 0px);
        }

        .offcanvas-kosmos .offcanvas-header {
            border-bottom: 1px solid rgba(255, 255, 255, 0.12);
            padding: 16px 18px;
        }

        .drawer-secao-titulo {
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #94a3b8;
            padding: 0 12px;
            margin: 14px 0 6px;
        }

        .drawer-secao-titulo:first-child {
            margin-top: 2px;
        }

        .drawer-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 11px 12px;
            border-radius: 12px;
            color: rgba(241, 245, 249, 0.88);
            text-decoration: none;
            font-size: 0.92rem;
            font-weight: 500;
            margin-bottom: 3px;
            transition: background-color 0.18s ease, color 0.18s ease, box-shadow 0.18s ease;
        }

        .drawer-link:hover,
        .drawer-link:active {
            background: rgba(59, 130, 246, 0.22);
            box-shadow: inset 0 0 0 1px rgba(147, 197, 253, 0.25);
            color: #ffffff;
        }

        .drawer-link.ativo {
            background: rgba(13, 110, 253, 0.36);
            box-shadow: inset 0 0 0 1px rgba(96, 165, 250, 0.45);
            color: #ffffff;
            font-weight: 600;
        }

        .drawer-link svg {
            color: #60a5fa;
            flex-shrink: 0;
        }

        .drawer-divisor {
            border-color: rgba(255, 255, 255, 0.12);
            margin: 14px 0;
        }

        .offcanvas-kosmos .offcanvas-footer {
            border-top: 1px solid rgba(255, 255, 255, 0.12);
            padding: 14px 18px;
        }

        /* =========================================================
           CONTEÚDO PRINCIPAL E CAMADAS (Z-INDEX 2 ACIMA DAS ESTRELAS)
           ========================================================= */
        main.conteudo-kosmos {
            position: static !important;
            z-index: auto !important;
            flex: 1 0 auto;
        }

        main.conteudo-kosmos > *:not(.fundo-estrelado):not(.ceu-animado):not(.modal):not(.offcanvas):not(.toast-container),
        .conteudo-sobre-fundo,
        footer {
            position: relative;
            z-index: 2;
        }

        @media (max-width: 991.98px) {
            body.com-nav-mobile main.conteudo-kosmos {
                padding-top: calc(74px + env(safe-area-inset-top, 0px));
            }
        }

        main.conteudo-kosmos > h1,
        main.conteudo-kosmos > .h1,
        main.conteudo-kosmos > h2,
        main.conteudo-kosmos > .h2,
        main.conteudo-kosmos > h3,
        main.conteudo-kosmos > .h3 {
            color: #ffffff;
            text-shadow: 0 2px 12px rgba(0, 0, 0, 0.85);
        }

        main.conteudo-kosmos > p,
        main.conteudo-kosmos > .text-muted,
        main.conteudo-kosmos > .text-secondary {
            color: rgba(248, 250, 252, 0.9) !important;
            text-shadow: 0 1px 10px rgba(0, 0, 0, 0.85);
        }

        .texto-sombra-fundo {
            text-shadow: 0 2px 12px rgba(0, 0, 0, 0.85);
        }
    </style>
</head>
<body class="<?= $exibirNav ? 'com-nav-mobile' : '' ?>">

<!-- Camada 0: fundo estrelado -->
<div class="fundo-estrelado" aria-hidden="true"></div>

<!-- Camada 1: estrelas cintilantes e 12 estrelas cadentes -->
<div class="ceu-animado" aria-hidden="true">
    <div class="estrelas-brilho" id="camada-estrelas-parallax"></div>
    <div class="estrela-cadente"></div>
    <div class="estrela-cadente"></div>
    <div class="estrela-cadente"></div>
    <div class="estrela-cadente"></div>
    <div class="estrela-cadente"></div>
    <div class="estrela-cadente"></div>
    <div class="estrela-cadente"></div>
    <div class="estrela-cadente"></div>
    <div class="estrela-cadente"></div>
    <div class="estrela-cadente"></div>
    <div class="estrela-cadente"></div>
    <div class="estrela-cadente"></div>
</div>

<?php if ($exibirNav): ?>
    <!-- =========================================================
         BARRA DESKTOP (Telas >= 992px)
         ========================================================= -->
    <nav class="navbar navbar-expand-lg navbar-dark navbar-kosmos mb-4 d-none d-lg-block">
        <div class="container">
            <a class="navbar-brand" href="/index.php">
                <span class="marca-logo-box"><?= $renderLogoKosmos() ?></span>
                <span>Kosmos</span>
            </a>

            <?php if ($usuarioMenu): ?>
                <div class="collapse navbar-collapse show">
                    <ul class="navbar-nav me-auto gap-lg-1 align-items-lg-center">
                        <li class="nav-item">
                            <a class="nav-link <?= $paginaAtual === 'minhas_escalas.php' ? 'active' : '' ?>" href="/minhas_escalas.php">
                                <span>Minhas escalas</span>
                                <?php if ($qtdEscalasPendentes > 0): ?>
                                    <span class="badge bg-warning text-dark badge-pendencia-nav" title="<?= $qtdEscalasPendentes ?> escala(s) aguardando confirmação">
                                        <?= $qtdEscalasPendentes ?>
                                    </span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $paginaAtual === 'bloqueios.php' ? 'active' : '' ?>" href="/bloqueios.php">Bloqueios</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $paginaAtual === 'trocas.php' ? 'active' : '' ?>" href="/trocas.php">
                                <span>Trocas</span>
                                <?php if ($qtdTrocasPendentes > 0): ?>
                                    <span class="badge bg-danger text-white badge-pendencia-nav" title="<?= $qtdTrocasPendentes ?> troca(s) pendente(s)">
                                        <?= $qtdTrocasPendentes ?>
                                    </span>
                                <?php endif; ?>
                            </a>
                        </li>

                        <?php if ($nivelMenu >= nivelPerfil('LIDER')): ?>
                            <li class="nav-item">
                                <a class="nav-link <?= $paginaAtual === 'lider_escalas.php' ? 'active' : '' ?>" href="/lider_escalas.php">Montar escala</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link <?= $paginaAtual === 'eventos.php' ? 'active' : '' ?>" href="/eventos.php">Eventos</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link <?= $paginaAtual === 'usuarios.php' ? 'active' : '' ?>" href="/usuarios.php">Pessoas</a>
                            </li>
                        <?php endif; ?>

                        <?php if ($nivelMenu >= nivelPerfil('ADMIN_IGREJA')): ?>
                            <li class="nav-item">
                                <a class="nav-link <?= $paginaAtual === 'eventos_padrao.php' ? 'active' : '' ?>" href="/eventos_padrao.php">Eventos padrões</a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link <?= $paginaAtual === 'departamentos.php' ? 'active' : '' ?>" href="/departamentos.php">Departamentos</a>
                            </li>
                        <?php endif; ?>

                        <?php if ($nivelMenu >= nivelPerfil('ADMIN_GERAL')): ?>
                            <li class="nav-item">
                                <a class="nav-link <?= $paginaAtual === 'igrejas.php' ? 'active' : '' ?>" href="/igrejas.php">Igrejas</a>
                            </li>
                        <?php endif; ?>
                    </ul>

                    <form method="POST" action="/logout.php" class="d-flex align-items-center gap-2 mb-0">
                        <span class="navbar-text small text-light"><?= e($usuarioMenu['nome']) ?></span>
                        <?= csrfCampo() ?>
                        <button type="submit" class="btn btn-outline-light btn-sm rounded-3">Sair</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </nav>

    <!-- =========================================================
         TOPO MOBILE (Some ao rolar para baixo, volta ao subir)
         ========================================================= -->
    <header class="app-topbar-mobile d-lg-none" id="app-topbar-mobile">
        <div class="app-topbar-inner">
            <a href="/index.php" class="app-topbar-marca">
                <span class="app-topbar-logo"><?= $renderLogoKosmos() ?></span>
                <span class="app-topbar-textos">
                    <span class="app-topbar-sub">Kosmos</span>
                    <span class="app-topbar-titulo"><?= e($tituloPagina) ?></span>
                </span>
            </a>

            <?php if ($usuarioMenu): ?>
                <button
                    type="button"
                    class="btn-topbar-menu"
                    data-bs-toggle="offcanvas"
                    data-bs-target="#menuLateralKosmos"
                    aria-controls="menuLateralKosmos"
                    aria-label="Abrir menu"
                >
                    <span>Menu</span>
                    <?php if ($totalPendenciasMenu > 0): ?>
                        <span class="badge bg-warning text-dark rounded-pill" style="font-size: 0.66rem; padding: 0.22rem 0.44rem;">
                            <?= $totalPendenciasMenu ?>
                        </span>
                    <?php endif; ?>
                    <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                        <path fill-rule="evenodd" d="M2.5 12a.5.5 0 0 1 .5-.5h10a.5.5 0 0 1 0 1H3a.5.5 0 0 1-.5-.5m0-4a.5.5 0 0 1 .5-.5h10a.5.5 0 0 1 0 1H3a.5.5 0 0 1-.5-.5m0-4a.5.5 0 0 1 .5-.5h10a.5.5 0 0 1 0 1H3a.5.5 0 0 1-.5-.5"/>
                    </svg>
                </button>
            <?php endif; ?>
        </div>
    </header>

    <?php if ($usuarioMenu): ?>
        <!-- =========================================================
             GAVETA LATERAL DIREITA MOBILE (Meu Serviço + Gestão + Sair)
             ========================================================= -->
        <div class="offcanvas offcanvas-end offcanvas-kosmos d-lg-none" tabindex="-1" id="menuLateralKosmos" aria-labelledby="menuLateralKosmosLabel">
            <div class="offcanvas-header">
                <div class="d-flex align-items-center gap-2">
                    <span class="app-topbar-logo"><?= $renderLogoKosmos() ?></span>
                    <div>
                        <div class="fw-bold text-white lh-sm" id="menuLateralKosmosLabel"><?= e($usuarioMenu['nome']) ?></div>
                        <span class="badge bg-primary-subtle text-primary-emphasis rounded-pill" style="font-size: 0.68rem;">
                            <?= e($usuarioMenu['perfil'] ?? 'Voluntário') ?>
                        </span>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Fechar"></button>
            </div>

            <div class="offcanvas-body px-3 py-3">
                <div class="drawer-secao-titulo">Meu serviço</div>

                <a class="drawer-link <?= $paginaAtual === 'minhas_escalas.php' ? 'ativo' : '' ?>" href="/minhas_escalas.php">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                        <path d="M10.854 7.146a.5.5 0 0 1 0 .708l-3 3a.5.5 0 0 1-.708 0l-1.5-1.5a.5.5 0 1 1 .708-.708L7.5 9.793l2.646-2.647a.5.5 0 0 1 .708 0"/>
                        <path d="M3.5 0a.5.5 0 0 1 .5.5V1h8V.5a.5.5 0 0 1 1 0V1h1a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V3a2 2 0 0 1 2-2h1V.5a.5.5 0 0 1 .5-.5M1 4v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V4z"/>
                    </svg>
                    <span class="flex-grow-1">Minhas escalas</span>
                    <?php if ($qtdEscalasPendentes > 0): ?>
                        <span class="badge bg-warning text-dark rounded-pill"><?= $qtdEscalasPendentes ?></span>
                    <?php endif; ?>
                </a>

                <a class="drawer-link <?= $paginaAtual === 'bloqueios.php' ? 'ativo' : '' ?>" href="/bloqueios.php">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                        <path d="M3.5 0a.5.5 0 0 1 .5.5V1h8V.5a.5.5 0 0 1 1 0V1h1a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V3a2 2 0 0 1 2-2h1V.5a.5.5 0 0 1 .5-.5M1 4v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V4z"/>
                        <path d="M6.146 7.146a.5.5 0 0 1 .708 0L8 8.293l1.146-1.147a.5.5 0 1 1 .708.708L8.707 9l1.147 1.146a.5.5 0 0 1-.708.708L8 9.707l-1.146 1.147a.5.5 0 0 1-.708-.708L7.293 9 6.146 7.854a.5.5 0 0 1 0-.708"/>
                    </svg>
                    <span>Bloqueios</span>
                </a>

                <a class="drawer-link <?= $paginaAtual === 'trocas.php' ? 'ativo' : '' ?>" href="/trocas.php">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                        <path fill-rule="evenodd" d="M1 11.5a.5.5 0 0 0 .5.5h11.793l-3.147 3.146a.5.5 0 0 0 .708.708l4-4a.5.5 0 0 0 0-.708l-4-4a.5.5 0 0 0-.708.708L13.293 11H1.5a.5.5 0 0 0-.5.5m14-7a.5.5 0 0 1-.5.5H2.707l3.147 3.146a.5.5 0 1 1-.708.708l-4-4a.5.5 0 0 1 0-.708l4-4a.5.5 0 1 1 .708.708L2.707 4H14.5a.5.5 0 0 1 .5.5"/>
                    </svg>
                    <span class="flex-grow-1">Trocas</span>
                    <?php if ($qtdTrocasPendentes > 0): ?>
                        <span class="badge bg-danger text-white rounded-pill"><?= $qtdTrocasPendentes ?></span>
                    <?php endif; ?>
                </a>

                <?php if ($nivelMenu >= nivelPerfil('LIDER')): ?>
                    <hr class="drawer-divisor">
                    <div class="drawer-secao-titulo">Gestão</div>

                    <a class="drawer-link <?= $paginaAtual === 'lider_escalas.php' ? 'ativo' : '' ?>" href="/lider_escalas.php">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                            <path d="M15.502 1.94a.5.5 0 0 1 0 .706L14.459 3.69l-2-2L13.502.646a.5.5 0 0 1 .707 0l1.293 1.293zm-1.75 2.456-2-2L4.939 9.21a.5.5 0 0 0-.121.196l-.805 2.414a.25.25 0 0 0 .316.316l2.414-.805a.5.5 0 0 0 .196-.12l6.813-6.814z"/>
                            <path fill-rule="evenodd" d="M1 13.5A1.5 1.5 0 0 0 2.5 15h11a1.5 1.5 0 0 0 1.5-1.5v-6a.5.5 0 0 0-1 0v6a.5.5 0 0 1-.5.5h-11a.5.5 0 0 1-.5-.5v-11a.5.5 0 0 1 .5-.5H9a.5.5 0 0 0 0-1H2.5A1.5 1.5 0 0 0 1 2.5z"/>
                        </svg>
                        <span>Montar escala</span>
                    </a>

                    <a class="drawer-link <?= $paginaAtual === 'eventos.php' ? 'ativo' : '' ?>" href="/eventos.php">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                            <path d="M4 .5a.5.5 0 0 0-1 0V1H2a2 2 0 0 0-2 2v1h16V3a2 2 0 0 0-2-2h-1V.5a.5.5 0 0 0-1 0V1H4zM16 14V5H0v9a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2"/>
                        </svg>
                        <span>Eventos</span>
                    </a>

                    <a class="drawer-link <?= $paginaAtual === 'usuarios.php' ? 'ativo' : '' ?>" href="/usuarios.php">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                            <path d="M7 14s-1 0-1-1 1-4 5-4 5 3 5 4-1 1-1 1zm4-6a3 3 0 1 0 0-6 3 3 0 0 0 0 6m-5.784 6A2.24 2.24 0 0 1 5 13c0-1.355.68-2.75 1.936-3.72A6.3 6.3 0 0 0 5 9c-4 0-5 3-5 4s1 1 1 1zM4.5 8a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5"/>
                        </svg>
                        <span>Pessoas</span>
                    </a>
                <?php endif; ?>

                <?php if ($nivelMenu >= nivelPerfil('ADMIN_IGREJA')): ?>
                    <a class="drawer-link <?= $paginaAtual === 'eventos_padrao.php' ? 'ativo' : '' ?>" href="/eventos_padrao.php">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                            <path d="M11 5.5a.5.5 0 0 1 .5-.5h2a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-.5.5h-2a.5.5 0 0 1-.5-.5z"/>
                            <path d="M2 2a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2zm13 2v5H1V4a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1m-1 9H2a1 1 0 0 1-1-1v-1h14v1a1 1 0 0 1-1 1"/>
                        </svg>
                        <span>Eventos padrões</span>
                    </a>

                    <a class="drawer-link <?= $paginaAtual === 'departamentos.php' ? 'ativo' : '' ?>" href="/departamentos.php">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                            <path d="M6 3.5A1.5 1.5 0 0 1 7.5 2h1A1.5 1.5 0 0 1 10 3.5v1A1.5 1.5 0 0 1 8.5 6v1H14a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-1 0V8h-5v.5a.5.5 0 0 1-1 0V8h-5v.5a.5.5 0 0 1-1 0v-1A.5.5 0 0 1 2 7h5.5V6A1.5 1.5 0 0 1 6 4.5z"/>
                            <path d="M1 11.5A1.5 1.5 0 0 1 2.5 10h3A1.5 1.5 0 0 1 7 11.5v1A1.5 1.5 0 0 1 5.5 14h-3A1.5 1.5 0 0 1 1 12.5zm8 0A1.5 1.5 0 0 1 10.5 10h3a1.5 1.5 0 0 1 1.5 1.5v1a1.5 1.5 0 0 1-1.5 1.5h-3A1.5 1.5 0 0 1 9 12.5z"/>
                        </svg>
                        <span>Departamentos</span>
                    </a>
                <?php endif; ?>

                <?php if ($nivelMenu >= nivelPerfil('ADMIN_GERAL')): ?>
                    <a class="drawer-link <?= $paginaAtual === 'igrejas.php' ? 'ativo' : '' ?>" href="/igrejas.php">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                            <path d="M6.5 14.5v-3.505c0-.245.25-.495.5-.495h2c.25 0 .5.25.5.5v3.5a.5.5 0 0 0 .5.5h4a.5.5 0 0 0 .5-.5v-7a.5.5 0 0 0-.146-.354L13 5.793V2.5a.5.5 0 0 0-.5-.5h-1a.5.5 0 0 0-.5.5v1.293L8.354 1.146a.5.5 0 0 0-.708 0l-6 6A.5.5 0 0 0 1.5 7.5v7a.5.5 0 0 0 .5.5h4a.5.5 0 0 0 .5-.5"/>
                        </svg>
                        <span>Igrejas</span>
                    </a>
                <?php endif; ?>
            </div>

            <div class="offcanvas-footer">
                <form method="POST" action="/logout.php" class="m-0">
                    <?= csrfCampo() ?>
                    <button type="submit" class="btn btn-outline-danger w-100 rounded-3 fw-semibold d-flex align-items-center justify-content-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                            <path fill-rule="evenodd" d="M10 12.5a.5.5 0 0 1-.5.5h-8a.5.5 0 0 1-.5-.5v-9a.5.5 0 0 1 .5-.5h8a.5.5 0 0 1 .5.5v2a.5.5 0 0 0 1 0v-2A1.5 1.5 0 0 0 9.5 2h-8A1.5 1.5 0 0 0 0 3.5v9A1.5 1.5 0 0 0 1.5 14h8a1.5 1.5 0 0 0 1.5-1.5v-2a.5.5 0 0 0-1 0z"/>
                            <path fill-rule="evenodd" d="M15.854 8.354a.5.5 0 0 0 0-.708l-3-3a.5.5 0 0 0-.708.708L14.293 7.5H5.5a.5.5 0 0 0 0 1h8.793l-2.147 2.146a.5.5 0 0 0 .708.708z"/>
                        </svg>
                        Sair da conta
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <script>
        (function () {
            const topbar = document.getElementById('app-topbar-mobile');
            if (topbar) {
                let ultimoScrollY = window.scrollY || 0;
                let ticking = false;

                function atualizarTopoMobile() {
                    const atualY = Math.max(0, window.scrollY || 0);
                    const drawerAberto = document.querySelector('.offcanvas.show');

                    if (drawerAberto || atualY <= 36) {
                        topbar.classList.remove('topbar-oculta');
                    } else if (atualY > ultimoScrollY + 8) {
                        topbar.classList.add('topbar-oculta');
                    } else if (atualY < ultimoScrollY - 8) {
                        topbar.classList.remove('topbar-oculta');
                    }

                    ultimoScrollY = atualY;
                    ticking = false;
                }

                window.addEventListener('scroll', function () {
                    if (!ticking) {
                        window.requestAnimationFrame(atualizarTopoMobile);
                        ticking = true;
                    }
                }, { passive: true });
            }

            // Parallax leve nas estrelas cintilantes (desktop com mouse)
            const camadaEstrelas = document.getElementById('camada-estrelas-parallax');
            if (camadaEstrelas && window.matchMedia('(pointer: fine)').matches) {
                let alvoX = 0;
                let alvoY = 0;
                let agendado = false;

                document.addEventListener('mousemove', function (e) {
                    alvoX = (e.clientX / window.innerWidth - 0.5) * -14;
                    alvoY = (e.clientY / window.innerHeight - 0.5) * -14;

                    if (!agendado) {
                        agendado = true;
                        requestAnimationFrame(function () {
                            camadaEstrelas.style.transform = 'translate3d(' + alvoX.toFixed(1) + 'px, ' + alvoY.toFixed(1) + 'px, 0)';
                            agendado = false;
                        });
                    }
                }, { passive: true });
            }
        })();
    </script>
<?php endif; ?>

<main class="container pb-5 conteudo-kosmos">
<?php flashExibir(); ?>