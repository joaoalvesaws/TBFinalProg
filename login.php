<?php
// src/login.php
// Tela pública de autenticação do sistema Kosmos.

require __DIR__ . '/includes/sessao.php';
require __DIR__ . '/includes/util.php';

// Se já estiver autenticado, vai direto para as escalas
if ((function_exists('usuarioAtual') && usuarioAtual()) || !empty($_SESSION['usuario_id'])) {
    redirecionar('/minhas_escalas.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerificar();

    $email = mb_strtolower(post('email'));
    $senha = $_POST['senha'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !is_string($senha) || $senha === '') {
        flash('danger', 'Informe seu e-mail e sua senha.');
    } else {
        $stmt = $pdo->prepare(
            'SELECT id, igreja_id, nome, email, senha_hash, perfil, ativo
               FROM usuarios
              WHERE email = ?
              LIMIT 1'
        );
        $stmt->execute([$email]);
        $conta = $stmt->fetch();

        if (!$conta || !password_verify($senha, $conta['senha_hash'])) {
            flash('danger', 'E-mail ou senha inválidos.');
        } elseif (!(int) $conta['ativo']) {
            flash('danger', 'Esta conta está desativada. Procure o administrador.');
        } else {
            session_regenerate_id(true);

            if (function_exists('iniciarSessaoUsuario')) {
                iniciarSessaoUsuario($conta);
            } else {
                $_SESSION['usuario_id'] = (int) $conta['id'];
            }

            if (function_exists('auditar')) {
                auditar($pdo, (int) $conta['id'], 'LOGIN_SUCESSO', 'usuarios', (int) $conta['id']);
            }

            redirecionar('/minhas_escalas.php');
        }
    }
}

$tituloPagina = 'Entrar';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="referrer" content="no-referrer">
    <title><?= e($tituloPagina) ?> | Escalas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        html {
            margin: 0;
            padding: 0;
            width: 100%;
            min-height: 100%;
            background-color: #090d16;
            overflow-x: hidden;
        }

        body {
            margin: 0;
            padding: 0;
            width: 100%;
            min-height: 100vh;
            min-height: 100dvh;
            background: transparent !important;
            overflow-x: hidden;
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
        }

        /* Camada fixa cobrindo toda a altura máxima (100lvh) + sangria contra barras do navegador mobile */
        .fundo-estrelado {
            position: fixed;
            top: -60px;
            left: -20px;
            right: -20px;
            bottom: -60px;
            min-height: calc(100lvh + 120px);
            z-index: 0;
            background-color: #090d16;
            background-image: linear-gradient(160deg, rgba(9, 13, 22, 0.58) 0%, rgba(13, 27, 48, 0.68) 100%), url('/img/fundoestrelado.jpg');
            background-position: center center;
            background-size: cover;
            background-repeat: no-repeat;
            pointer-events: none;
        }

        /* Estrelas cintilantes e estrelas cadentes */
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

        .estrela-cadente:nth-child(3) {
            top: 22%;
            left: 96%;
            width: 95px;
            animation-delay: 1.4s;
            animation-duration: 7.2s;
        }

        .estrela-cadente:nth-child(4) {
            top: 4%;
            left: 55%;
            width: 115px;
            animation-delay: 2.7s;
            animation-duration: 7.8s;
        }

        .estrela-cadente:nth-child(5) {
            top: 14%;
            left: 38%;
            width: 100px;
            animation-delay: 0.8s;
            animation-duration: 6.4s;
        }

        .estrela-cadente:nth-child(6) {
            top: 32%;
            left: 88%;
            width: 120px;
            animation-delay: 3.5s;
            animation-duration: 7.0s;
        }

        .estrela-cadente:nth-child(7) {
            top: 2%;
            left: 72%;
            width: 90px;
            animation-delay: 4.3s;
            animation-duration: 6.1s;
        }

        .estrela-cadente:nth-child(8) {
            top: 42%;
            left: 94%;
            width: 105px;
            animation-delay: 5.1s;
            animation-duration: 8.1s;
        }

        .estrela-cadente:nth-child(9) {
            top: 10%;
            left: 24%;
            width: 95px;
            animation-delay: 1.9s;
            animation-duration: 6.7s;
        }

        .estrela-cadente:nth-child(10) {
            top: 27%;
            left: 64%;
            width: 110px;
            animation-delay: 3.9s;
            animation-duration: 7.4s;
        }

        .estrela-cadente:nth-child(11) {
            top: 6%;
            left: 91%;
            width: 125px;
            animation-delay: 5.8s;
            animation-duration: 6.9s;
        }

        .estrela-cadente:nth-child(12) {
            top: 36%;
            left: 48%;
            width: 85px;
            animation-delay: 6.4s;
            animation-duration: 7.6s;
        }

        .estrela-cadente:nth-child(13) {
            top: 18%;
            left: 76%;
            width: 100px;
            animation-delay: 7.2s;
            animation-duration: 6.3s;
        }

        @keyframes meteoro {
            0% { opacity: 0; transform: translate3d(0, 0, 0) rotate(-35deg); }
            6% { opacity: 1; }
            20% { opacity: 0; transform: translate3d(-520px, 360px, 0) rotate(-35deg); }
            100% { opacity: 0; transform: translate3d(-520px, 360px, 0) rotate(-35deg); }
        }

        .camada-conteudo {
            position: relative;
            z-index: 1;
        }

        /* Logo Kosmos média-pequena com brilho suave nas bordas (sem luz azul) */
        .logo-kosmos-login {
            width: 46px;
            height: 46px;
            border-radius: 13px;
            background: rgba(9, 13, 22, 0.86);
            border: 1px solid rgba(255, 255, 255, 0.34);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 6px;
            cursor: pointer;
            user-select: none;
            -webkit-tap-highlight-color: transparent;
            box-shadow:
                0 0 12px rgba(255, 255, 255, 0.16),
                inset 0 0 8px rgba(255, 255, 255, 0.10);
            transition: border-color 0.25s ease, box-shadow 0.25s ease, transform 0.2s ease;
        }

        @media (min-width: 768px) {
            .logo-kosmos-login {
                width: 52px;
                height: 52px;
                border-radius: 14px;
            }
        }

        .logo-kosmos-login:hover,
        .logo-kosmos-login:active,
        .logo-kosmos-login.luz-ativa {
            border-color: rgba(255, 255, 255, 0.65);
            box-shadow:
                0 0 16px rgba(255, 255, 255, 0.28),
                inset 0 0 10px rgba(255, 255, 255, 0.18);
        }

        /* Textos ampliados do lado esquerdo */
        .bloco-apresentacao {
            max-width: 620px;
        }

        .titulo-hero-login {
            font-size: clamp(1.85rem, 3.3vw, 2.95rem);
            line-height: 1.15;
            letter-spacing: -0.02em;
            text-shadow: 0 2px 14px rgba(0, 0, 0, 0.85);
        }

        .subtitulo-hero-login {
            font-size: 1.2rem;
            line-height: 1.65;
            border-left: 2px solid rgba(255, 255, 255, 0.32);
            padding-left: 1.1rem;
            text-shadow: 0 1px 10px rgba(0, 0, 0, 0.85);
        }

        /* Caixa branca compacta do formulário */
        .card-login {
            max-width: 350px;
            box-shadow: 0 18px 45px rgba(0, 0, 0, 0.48);
        }

        /* Feedback visual suave ao focar nos campos */
        .campo-login {
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }
        .campo-login:focus {
            border-color: #0d6efd !important;
            box-shadow: 0 0 0 0.22rem rgba(13, 110, 253, 0.18) !important;
        }
        .grupo-senha {
            border-radius: 0.5rem;
            transition: box-shadow 0.2s ease;
        }
        .grupo-senha:focus-within {
            box-shadow: 0 0 0 0.22rem rgba(13, 110, 253, 0.18);
        }
        .grupo-senha:focus-within .form-control,
        .grupo-senha:focus-within .btn-olho {
            border-color: #0d6efd !important;
        }
        .grupo-senha .form-control:focus {
            box-shadow: none !important;
        }
        .btn-olho:hover {
            color: #0d6efd !important;
        }

        /* Botão entrar com reflexo de luz deslizante */
        .btn-entrar {
            position: relative;
            overflow: hidden;
            transition: transform 0.15s ease, box-shadow 0.2s ease;
        }
        .btn-entrar::after {
            content: "";
            position: absolute;
            top: 0;
            left: -120%;
            width: 65%;
            height: 100%;
            background: linear-gradient(
                100deg,
                transparent 0%,
                rgba(255, 255, 255, 0.28) 50%,
                transparent 100%
            );
            animation: brilhoBotao 4.2s ease-in-out infinite;
            pointer-events: none;
        }
        @keyframes brilhoBotao {
            0%, 60% { left: -120%; }
            100% { left: 160%; }
        }
        .btn-entrar:hover {
            box-shadow: 0 6px 16px rgba(13, 110, 253, 0.34);
        }
        .btn-entrar:active {
            transform: scale(0.99);
        }

        /* Padrão do rodapé das demais páginas sobre o fundo estrelado */
        footer {
            position: relative;
            z-index: 1;
            background: transparent !important;
            color: rgba(255, 255, 255, 0.75) !important;
            border-color: rgba(255, 255, 255, 0.15) !important;
            padding-bottom: max(1rem, env(safe-area-inset-bottom));
        }
        footer a {
            color: rgba(255, 255, 255, 0.85) !important;
        }
        footer a:hover {
            color: #ffffff !important;
        }
    </style>
</head>
<body class="text-dark d-flex flex-column">

<!-- Fundo estrelado fixo em tela cheia -->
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

<main class="container-fluid px-0 pt-3 pb-4 py-md-4 flex-grow-1 d-flex flex-column camada-conteudo">
    <!-- Topo: logo centralizada acima do título no mobile e na parte superior esquerda no desktop -->
    <header class="w-100 px-4 px-lg-5 pt-1 pt-md-2 pb-2 pb-md-0 text-center text-md-start">
        <div class="logo-kosmos-login" id="logo-kosmos" role="button" tabindex="0" aria-label="Logo Kosmos">
            <svg class="w-100 h-100 d-block" viewBox="0 0 200 200" xmlns="http://www.w3.org/2000/svg" role="img" aria-hidden="true">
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
    </header>

    <div class="row g-0 w-100 flex-grow-1 flex-column flex-md-row align-items-center justify-content-center">

        <!-- Lado Esquerdo: Título e descrição original -->
        <section class="col-12 col-md-7 d-flex align-items-center pt-1 pb-3 py-md-5">
            <div class="w-100 px-4 px-lg-5 mx-auto text-center text-md-start bloco-apresentacao">
                <h1 class="fw-bold text-white mb-0 mb-md-4 titulo-hero-login">
                    Kosmos: a rotina da equipe em harmonia
                </h1>

                <!-- Parágrafo oculto no mobile para priorizar o formulário -->
                <p class="text-light mb-0 d-none d-md-block subtitulo-hero-login">
                    <strong class="text-white fw-semibold">Gestão de escalas e plantões.</strong>
                    Administradores montam a equipe e o calendário; a equipe consulta turnos, informa indisponibilidade e solicita trocas.
                </p>
            </div>
        </section>

        <!-- Lado Direito: Caixa branca compacta -->
        <section class="col-12 col-md-5 d-flex flex-column align-items-center justify-content-center pt-2 pb-3 py-md-4 px-3 px-sm-4">
            <div class="w-100 bg-white text-dark rounded-4 p-3 p-sm-4 card-login">
                <?php flashExibir(); ?>

                <h2 class="h5 fw-bold text-dark mb-1">Entrar</h2>
                <p class="text-secondary small mb-3">Use o usuário e a senha fornecidos pelo administrador.</p>

                <form method="POST" autocomplete="on">
                    <?= csrfCampo() ?>

                    <div class="mb-2 pb-1">
                        <label for="email" class="form-label text-uppercase text-secondary fw-semibold mb-1" style="font-size: 0.7rem; letter-spacing: 0.06em;">
                            E-mail
                        </label>
                        <input
                            type="email"
                            class="form-control bg-white text-dark border border-secondary-subtle rounded-3 campo-login"
                            id="email"
                            name="email"
                            required
                            autofocus
                            autocomplete="username"
                            placeholder="seu@email.com"
                            value="<?= antigo('email') ?>"
                        >
                    </div>

                    <div class="mb-3">
                        <label for="senha" class="form-label text-uppercase text-secondary fw-semibold mb-1" style="font-size: 0.7rem; letter-spacing: 0.06em;">
                            Senha
                        </label>
                        <div class="input-group grupo-senha">
                            <input
                                type="password"
                                class="form-control bg-white text-dark border border-secondary-subtle border-end-0 rounded-start-3"
                                id="senha"
                                name="senha"
                                required
                                autocomplete="current-password"
                            >
                            <button
                                type="button"
                                id="btn-alternar-senha"
                                class="btn bg-white text-secondary border border-secondary-subtle border-start-0 rounded-end-3 d-flex align-items-center px-3 btn-olho"
                                aria-label="Mostrar senha"
                                title="Mostrar ou ocultar senha"
                            >
                                <!-- Olho cortado (senha oculta por padrão) -->
                                <svg id="icone-olho-fechado" xmlns="http://www.w3.org/2000/svg" width="17" height="17" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                                    <path d="M13.359 11.238C15.06 9.72 16 8 16 8s-3-5.5-8-5.5a7 7 0 0 0-2.79.588l.77.771A6 6 0 0 1 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755q-.247.248-.517.486z"/>
                                    <path d="M11.297 9.176a3.5 3.5 0 0 0-4.474-4.474l.823.823a2.5 2.5 0 0 1 2.829 2.829zm-2.943 1.299.822.822a3.5 3.5 0 0 1-4.474-4.474l.823.823a2.5 2.5 0 0 0 2.829 2.829"/>
                                    <path d="M3.35 5.47q-.27.24-.518.487A13 13 0 0 0 1.172 8l.195.288c.335.48.83 1.12 1.465 1.755C4.121 11.332 5.881 12.5 8 12.5c.716 0 1.39-.133 2.02-.36l.77.772A7 7 0 0 1 8 13.5C3 13.5 0 8 0 8s.939-1.721 2.641-3.238l.708.709zm10.296 8.884-12-12 .708-.708 12 12z"/>
                                </svg>
                                <!-- Olho aberto (senha visível) -->
                                <svg id="icone-olho-aberto" class="d-none" xmlns="http://www.w3.org/2000/svg" width="17" height="17" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                                    <path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8M1.173 8a13 13 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5s3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5s-3.879-1.168-5.168-2.457A13 13 0 0 1 1.172 8z"/>
                                    <path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5M4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0"/>
                                </svg>
                            </button>
                        </div>
                        <div id="aviso-capslock" class="d-none mt-1">
                            <span class="d-inline-flex align-items-center gap-1 text-warning-emphasis" style="font-size: 0.75rem;">
                                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                                    <path d="M7.27 1.047a1 1 0 0 1 1.46 0l6.345 6.77c.6.638.146 1.683-.73 1.683H11.5v1a1 1 0 0 1-1 1h-5a1 1 0 0 1-1-1v-1H1.654C.78 9.5.326 8.455.924 7.816zM4.5 13.5a.5.5 0 0 1 .5-.5h6a.5.5 0 0 1 0 1H5a.5.5 0 0 1-.5-.5"/>
                                </svg>
                                Caps Lock ativado
                            </span>
                        </div>
                    </div>

                    <button
                        type="submit"
                        class="btn btn-primary w-100 rounded-3 fw-semibold py-2 btn-entrar"
                        data-enviando="Entrando..."
                    >
                        Entrar
                    </button>
                </form>

                <!-- Links de suporte ao usuário -->
                <div class="text-center mt-2 pt-1">
                    <a class="link-secondary small text-decoration-none" href="/recuperar_senha.php">
                        Esqueci minha senha
                    </a>
                </div>

                <hr class="my-2 text-secondary-subtle">

                <div class="text-center">
                    <button
                        type="button"
                        id="btn-ajuda-acesso"
                        class="btn btn-link btn-sm text-primary text-decoration-none p-0 small"
                        aria-expanded="false"
                        aria-controls="box-ajuda-acesso"
                    >
                        Primeiro acesso? Saiba como entrar
                    </button>

                    <div
                        id="box-ajuda-acesso"
                        role="alert"
                        class="d-none mt-2 p-2 px-3 rounded-3 bg-primary-subtle border border-primary-subtle text-start small text-dark"
                    >
                        O cadastro no <strong>Kosmos</strong> é feito exclusivamente pelo administrador ou líder. Solicite a ele a criação do seu usuário e defina sua senha.
                    </div>
                </div>
            </div>
        </section>

    </div>
</main>

<script>
    (function () {
        // Alternar visualização da senha: olho cortado quando oculta, olho aberto quando visível
        const btnSenha = document.getElementById('btn-alternar-senha');
        const inputSenha = document.getElementById('senha');
        const olhoAberto = document.getElementById('icone-olho-aberto');
        const olhoFechado = document.getElementById('icone-olho-fechado');
        const avisoCaps = document.getElementById('aviso-capslock');

        if (btnSenha && inputSenha) {
            btnSenha.addEventListener('click', function () {
                const oculta = inputSenha.type === 'password';
                inputSenha.type = oculta ? 'text' : 'password';
                olhoAberto.classList.toggle('d-none', !oculta);
                olhoFechado.classList.toggle('d-none', oculta);
                btnSenha.setAttribute('aria-label', oculta ? 'Ocultar senha' : 'Mostrar senha');
            });
        }

        // Aviso automático de Caps Lock no campo de senha
        if (inputSenha && avisoCaps) {
            function verificarCapsLock(evento) {
                if (typeof evento.getModifierState === 'function') {
                    const ativo = evento.getModifierState('CapsLock');
                    avisoCaps.classList.toggle('d-none', !ativo);
                }
            }
            inputSenha.addEventListener('keydown', verificarCapsLock);
            inputSenha.addEventListener('keyup', verificarCapsLock);
            inputSenha.addEventListener('blur', function () {
                avisoCaps.classList.add('d-none');
            });
        }

        // Exibir/ocultar orientação de primeiro acesso
        const btnAjuda = document.getElementById('btn-ajuda-acesso');
        const boxAjuda = document.getElementById('box-ajuda-acesso');

        if (btnAjuda && boxAjuda) {
            btnAjuda.addEventListener('click', function () {
                const escondido = boxAjuda.classList.toggle('d-none');
                btnAjuda.setAttribute('aria-expanded', String(!escondido));
            });
        }

        // Brilho suave temporário na borda da logo ao tocar ou clicar
        const logo = document.getElementById('logo-kosmos');
        if (logo) {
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
        }

        // Parallax leve nas estrelas cintilantes (somente desktop com mouse)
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

<?php include __DIR__ . '/includes/rodape.php'; ?>