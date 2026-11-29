<?php
require_once 'includes/sessao.php';
exigirLogin();

$apk = __DIR__ . '/downloads/kosmos.apk';
$existeApk = file_exists($apk);
$versaoData = $existeApk ? date('d/m/Y \à\s H:i', filemtime($apk)) : null;
$tamanhoMb  = $existeApk ? number_format(filesize($apk) / 1048576, 1, ',', '.') . ' MB' : null;

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$urlApk = $scheme . '://' . $host . '/downloads/kosmos.apk';

$titulo = 'Aplicativo Kosmos';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') ?></title>

    <style>
        * {
            box-sizing: border-box;
        }

        html, body {
            margin: 0;
            padding: 0;
            width: 100%;
            min-height: 100%;
            background-color: #090d16;
            color: #0f172a;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
            overflow-x: clip;
            touch-action: pan-y;
            -webkit-overflow-scrolling: touch;
        }

        /* Fundo estrelado padrão */
        .fundo-estrelado {
            position: fixed;
            inset: -40px;
            z-index: 0;
            background-color: #090d16;
            background-image:
                radial-gradient(circle at 50% 25%, rgba(13, 110, 253, 0.24) 0%, transparent 60%),
                linear-gradient(160deg, rgba(9, 13, 22, 0.56) 0%, rgba(13, 27, 48, 0.74) 100%),
                url('/img/fundoestrelado.jpg'),
                url('img/fundoestrelado.jpg');
            background-position: center center;
            background-size: cover;
            background-repeat: no-repeat;
            pointer-events: none;
        }

        /* Estrelas cintilantes e 12 estrelas cadentes */
        .ceu-animado {
            position: fixed;
            inset: 0;
            z-index: 0;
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

        /* Palco central ajustado para caber tudo em uma única tela */
        .container-app {
            position: relative;
            z-index: 1;
            min-height: 100svh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 16px 18px;
        }

        .area-conteudo {
            width: 100%;
            max-width: 470px;
        }

        /* Link de retorno acima da caixa branca */
        .topo-retorno {
            display: flex;
            justify-content: flex-start;
            margin-bottom: 12px;
        }

        .link-voltar-web {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 8px 15px;
            border-radius: 999px;
            color: rgba(255, 255, 255, 0.92);
            text-decoration: none;
            font-size: 0.85rem;
            font-weight: 600;
            background: rgba(15, 23, 42, 0.62);
            border: 1px solid rgba(255, 255, 255, 0.18);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            box-shadow: 0 6px 18px rgba(0, 0, 0, 0.28);
            transition: background-color 0.18s ease, color 0.18s ease, transform 0.18s ease;
        }

        .link-voltar-web:hover {
            background: rgba(15, 23, 42, 0.86);
            color: #ffffff;
            transform: translateY(-1px);
        }

        /* Caixa branca ampla e compacta na altura para caber em 1 tela */
        .card-app {
            width: 100%;
            background: #ffffff;
            color: #0f172a;
            border-radius: 24px;
            padding: 26px 24px 22px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.58);
            text-align: center;
        }

        .badge-plataforma {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 12px;
            margin-bottom: 12px;
            border-radius: 999px;
            background-color: #eff6ff;
            color: #0d6efd;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }

        /* Logo Kosmos com iluminação apenas nas bordas ao passar o mouse ou tocar */
        .logo-wrapper {
            width: 82px;
            height: 82px;
            margin: 0 auto 12px;
            border-radius: 20px;
            background: #000000;
            border: 2px solid rgba(255, 255, 255, 0.14);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 8px;
            cursor: pointer;
            user-select: none;
            -webkit-tap-highlight-color: transparent;
            box-shadow: 0 10px 22px rgba(9, 13, 22, 0.22);
            transition: border-color 0.25s ease, box-shadow 0.25s ease;
        }

        .logo-wrapper:hover,
        .logo-wrapper:active,
        .logo-wrapper.luz-ativa {
            border-color: #38bdf8;
            box-shadow:
                0 0 0 2px rgba(56, 189, 248, 0.4),
                0 0 14px rgba(13, 110, 253, 0.65),
                inset 0 0 10px rgba(56, 189, 248, 0.35);
        }

        .logo-svg {
            width: 100%;
            height: 100%;
            display: block;
        }

        h1 {
            margin: 0 0 8px;
            font-size: 1.55rem;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: #0f172a;
        }

        .info {
            max-width: 400px;
            margin: 0 auto 20px;
            font-size: 0.93rem;
            line-height: 1.55;
            color: #475569;
        }

        /* Botão azul "Instalar" */
        .botao-instalar {
            position: relative;
            overflow: hidden;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            width: 100%;
            background: linear-gradient(135deg, #0d6efd 0%, #0b5ed7 100%);
            color: #ffffff;
            text-decoration: none;
            padding: 14px 26px;
            border-radius: 14px;
            font-size: 1.05rem;
            font-weight: 700;
            letter-spacing: 0.01em;
            box-shadow: 0 12px 26px rgba(13, 110, 253, 0.36);
            transition: transform 0.18s ease, box-shadow 0.2s ease, filter 0.2s ease;
        }

        .botao-instalar::after {
            content: "";
            position: absolute;
            top: 0;
            left: -120%;
            width: 70%;
            height: 100%;
            background: linear-gradient(
                100deg,
                transparent 0%,
                rgba(255, 255, 255, 0.34) 50%,
                transparent 100%
            );
            animation: brilhoBotao 3.6s ease-in-out infinite;
        }

        @keyframes brilhoBotao {
            0%, 55% { left: -120%; }
            100% { left: 160%; }
        }

        .botao-instalar:hover {
            filter: brightness(1.06);
            transform: translateY(-2px);
            box-shadow: 0 16px 32px rgba(13, 110, 253, 0.48);
        }

        .botao-instalar:active {
            transform: translateY(0) scale(0.99);
        }

        /* Guia rápido expansível de instalação no Android */
        .guia-android {
            margin-top: 12px;
            text-align: left;
            border-radius: 13px;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            overflow: hidden;
        }

        .guia-android summary {
            list-style: none;
            cursor: pointer;
            padding: 10px 14px;
            font-size: 0.83rem;
            font-weight: 600;
            color: #334155;
            display: flex;
            align-items: center;
            justify-content: space-between;
            user-select: none;
            transition: background-color 0.15s ease;
        }

        .guia-android summary::-webkit-details-marker {
            display: none;
        }

        .guia-android summary:hover {
            background-color: #f1f5f9;
        }

        .guia-android-titulo {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #0d6efd;
        }

        .guia-chevron {
            transition: transform 0.2s ease;
            color: #64748b;
        }

        .guia-android[open] .guia-chevron {
            transform: rotate(180deg);
        }

        .guia-passos {
            margin: 0;
            padding: 4px 16px 12px 32px;
            border-top: 1px solid #e2e8f0;
            font-size: 0.81rem;
            line-height: 1.5;
            color: #475569;
        }

        .guia-passos li {
            margin-top: 6px;
        }

        .guia-passos strong {
            color: #0f172a;
        }

        /* QR Code exclusivo para computador */
        .coluna-qr-desktop {
            display: none;
        }

        /* Rodapé interno do card */
        .meta-versao {
            margin-top: 16px;
            padding-top: 14px;
            border-top: 1px solid #e2e8f0;
            font-size: 0.82rem;
            color: #64748b;
        }

        .badges-info {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 6px;
        }

        .badge-versao {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 999px;
            background-color: #f1f5f9;
            color: #334155;
            font-weight: 600;
            font-size: 0.79rem;
        }

        .data-atualizacao {
            display: block;
            margin-top: 6px;
            font-size: 0.76rem;
            color: #94a3b8;
        }

        /* Layout amplo em duas colunas no computador para caber 100% em uma página */
        @media (min-width: 768px) {
            .area-conteudo {
                max-width: 780px;
            }

            .card-app {
                padding: 36px 38px;
                text-align: left;
            }

            .card-grid {
                display: grid;
                grid-template-columns: 1.25fr 0.85fr;
                gap: 32px;
                align-items: center;
            }

            .cabecalho-app {
                display: flex;
                align-items: center;
                gap: 16px;
                margin-bottom: 14px;
            }

            .logo-wrapper {
                margin: 0;
                width: 84px;
                height: 84px;
                flex-shrink: 0;
            }

            .info {
                margin: 0 0 22px;
                max-width: none;
            }

            .badges-info {
                justify-content: flex-start;
            }

            .coluna-qr-desktop {
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                text-align: center;
                padding: 24px 20px;
                border-radius: 20px;
                background: #f8fafc;
                border: 1px dashed #cbd5e1;
            }

            .qr-img {
                width: 164px;
                height: 164px;
                border-radius: 14px;
                background: #ffffff;
                padding: 8px;
                border: 1px solid #e2e8f0;
                box-shadow: 0 6px 16px rgba(15, 23, 42, 0.06);
                margin-bottom: 14px;
            }

            .qr-texto-titulo {
                font-size: 0.92rem;
                font-weight: 700;
                color: #0f172a;
                margin-bottom: 5px;
            }

            .qr-texto-desc {
                font-size: 0.8rem;
                line-height: 1.45;
                color: #64748b;
            }
        }
    </style>
</head>
<body>

    <div class="fundo-estrelado" aria-hidden="true"></div>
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

    <main class="container-app">
        <div class="area-conteudo">
            <!-- Link de retorno posicionado acima da caixa branca -->
            <div class="topo-retorno">
                <a href="/minhas_escalas.php" class="link-voltar-web">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                        <path fill-rule="evenodd" d="M15 8a.5.5 0 0 0-.5-.5H2.707l3.147-3.146a.5.5 0 1 0-.708-.708l-4 4a.5.5 0 0 0 0 .708l4 4a.5.5 0 0 0 .708-.708L2.707 8.5H14.5A.5.5 0 0 0 15 8"/>
                    </svg>
                    Continuar na versão web
                </a>
            </div>

            <!-- Caixa branca ampliada -->
            <div class="card-app">
                <div class="card-grid">
                    <!-- Coluna Principal -->
                    <div>
                        <div class="cabecalho-app">
                            <div class="logo-wrapper" id="logo-kosmos" role="button" tabindex="0" aria-label="Logo Kosmos">
                                <svg class="logo-svg" viewBox="0 0 200 200" xmlns="http://www.w3.org/2000/svg" role="img" aria-hidden="true">
                                    <circle cx="100" cy="34" r="24" fill="#cfd6de"/>
                                    <circle cx="100" cy="166" r="24" fill="#cfd6de"/>
                                    <circle cx="34" cy="100" r="24" fill="#cfd6de"/>
                                    <circle cx="166" cy="100" r="24" fill="#cfd6de"/>

                                    <path d="M 68 68 L 36 68 A 32 32 0 0 1 68 36 Z" fill="#cfd6de"/>
                                    <path d="M 132 68 L 132 36 A 32 32 0 0 1 164 68 Z" fill="#cfd6de"/>
                                    <path d="M 132 132 L 164 132 A 32 32 0 0 1 132 164 Z" fill="#cfd6de"/>
                                    <path d="M 68 132 L 68 164 A 32 32 0 0 1 36 132 Z" fill="#cfd6de"/>

                                    <text x="100" y="96" text-anchor="middle" fill="#ffffff" font-family="'Arial Narrow', 'Roboto Condensed', 'Segoe UI', Arial, sans-serif" font-weight="900" font-size="27" letter-spacing="0.5">KOS</text>
                                    <text x="100" y="122" text-anchor="middle" fill="#ffffff" font-family="'Arial Narrow', 'Roboto Condensed', 'Segoe UI', Arial, sans-serif" font-weight="900" font-size="27" letter-spacing="0.5">MOS</text>
                                </svg>
                            </div>

                            <div>
                                <div class="badge-plataforma">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                                        <path d="M2.76 3.061a.5.5 0 0 1 .679.2l1.283 2.352A8.9 8.9 0 0 1 8 5a8.9 8.9 0 0 1 3.278.613l1.283-2.352a.5.5 0 1 1 .878.478l-1.252 2.295C14.475 7.266 16 9.477 16 12H0c0-2.523 1.525-4.734 3.813-5.966L2.56 3.74a.5.5 0 0 1 .2-.678ZM5 10a1 1 0 1 0 0-2 1 1 0 0 0 0 2m6 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2"/>
                                    </svg>
                                    Android • APK Direto
                                </div>
                                <h1>Aplicativo Kosmos</h1>
                            </div>
                        </div>

                        <div class="info">
                            Instale a versão mais recente do aplicativo para receber notificações,
                            consultar escalas e acompanhar suas atividades.
                        </div>

                        <a class="botao-instalar" href="/downloads/kosmos.apk" download>
                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                                <path d="M.5 9.9a.5.5 0 0 1 .5.5v2.5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-2.5a.5.5 0 0 1 1 0v2.5a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2v-2.5a.5.5 0 0 1 .5-.5"/>
                                <path d="M7.646 11.854a.5.5 0 0 0 .708 0l3-3a.5.5 0 0 0-.708-.708L8.5 10.293V1.5a.5.5 0 0 0-1 0v8.793L5.354 8.146a.5.5 0 1 0-.708.708z"/>
                            </svg>
                            Instalar
                        </a>

                        <details class="guia-android">
                            <summary>
                                <span class="guia-android-titulo">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                                        <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14m0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16"/>
                                        <path d="m8.93 6.588-2.29.287-.082.38.45.083c.294.07.352.176.288.469l-.738 3.468c-.194.897.105 1.319.808 1.319.545 0 1.178-.252 1.465-.598l.088-.416c-.2.176-.492.246-.686.246-.275 0-.375-.193-.304-.533zM9 4.5a1 1 0 1 1-2 0 1 1 0 0 1 2 0"/>
                                    </svg>
                                    Como instalar no Android?
                                </span>
                                <svg class="guia-chevron" xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M1.646 4.646a.5.5 0 0 1 .708 0L8 10.293l5.646-5.647a.5.5 0 0 1 .708.708l-6 6a.5.5 0 0 1-.708 0l-6-6a.5.5 0 0 1 0-.708"/>
                                </svg>
                            </summary>
                            <ol class="guia-passos">
                                <li>Toque no botão azul <strong>Instalar</strong> para baixar o arquivo <code>kosmos.apk</code>.</li>
                                <li>Abra o arquivo concluído na barra de notificações ou na pasta <strong>Downloads</strong>.</li>
                                <li>Se o Android pedir permissão, toque em <strong>Configurações</strong> e ative <strong>Permitir desta fonte</strong> para finalizar.</li>
                            </ol>
                        </details>

                        <div class="meta-versao">
                            <div class="badges-info">
                                <span class="badge-versao">Versão 1.0.0</span>
                                <?php if ($tamanhoMb): ?>
                                    <span class="badge-versao"><?= htmlspecialchars($tamanhoMb, ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if ($versaoData): ?>
                                <span class="data-atualizacao">Atualizado em <?= htmlspecialchars($versaoData, ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Coluna Direita: QR Code (visível no computador) -->
                    <div class="coluna-qr-desktop">
                        <img
                            class="qr-img"
                            src="https://api.qrserver.com/v1/create-qr-code/?size=220x220&margin=4&data=<?= rawurlencode($urlApk) ?>"
                            alt="QR Code para baixar o APK no celular"
                            loading="lazy"
                            onerror="this.closest('.coluna-qr-desktop').style.display='none'"
                        >
                        <div class="qr-texto-titulo">Instale pelo celular</div>
                        <div class="qr-texto-desc">
                            Aponte a câmera do seu Android para o QR Code acima para baixar o APK diretamente.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
        (function () {
            const logo = document.getElementById('logo-kosmos');
            if (!logo) return;

            let timerLuz = null;

            function ativarLuzTemporaria() {
                logo.classList.add('luz-ativa');
                clearTimeout(timerLuz);
                timerLuz = setTimeout(function () {
                    logo.classList.remove('luz-ativa');
                }, 900);
            }

            logo.addEventListener('touchstart', ativarLuzTemporaria, { passive: true });
            logo.addEventListener('click', ativarLuzTemporaria);
        })();
    </script>

</body>
</html>