<?php
// src/recuperar_senha.php
// "Esqueci minha senha". Pública.
// Por segurança, a resposta é SEMPRE a mesma, exista o e-mail ou não
// (assim ninguém descobre quais e-mails têm conta).

require __DIR__ . '/includes/sessao.php';
require __DIR__ . '/includes/util.php';

$pedidoFeito = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerificar();
    $email = mb_strtolower(post('email'));

    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $s = $pdo->prepare('SELECT id, nome FROM usuarios WHERE email = ? AND ativo = 1');
        $s->execute([$email]);
        $alvo = $s->fetch();

        if ($alvo) {
            // Limite: um pedido a cada 2 minutos por pessoa (evita encher a caixa de e-mail dela)
            $recente = $pdo->prepare(
                "SELECT 1 FROM tokens_senha
                  WHERE usuario_id = ? AND tipo = 'RECUPERACAO'
                    AND criado_em > (NOW() - INTERVAL 2 MINUTE)
                  LIMIT 1"
            );
            $recente->execute([$alvo['id']]);

            if (!$recente->fetch()) {
                $link = enviarConviteSenha($pdo, $alvo, 'RECUPERACAO');
                auditar($pdo, (int) $alvo['id'], 'RECUPERACAO_SOLICITADA', 'usuarios', (int) $alvo['id']);
                avisarLinkEmDesenvolvimento($link);
            }
        }
    }

    $pedidoFeito = true;   // mesma resposta em qualquer caso
}

$tituloPagina = 'Recuperar senha';
$ocultarTopo = true; // Caso decida tratar via PHP no topo.php
include __DIR__ . '/includes/topo.php';
?>
<style>
    /* Oculta a barra do topo caso seja renderizada pelo topo.php */
    header, nav.navbar {
        display: none !important;
    }

    /* Libera a rolagem vertical e remove espaçamento reservado ao topo */
    html {
        margin: 0;
        padding: 0;
        height: auto !important;
        min-height: 100%;
        background-color: #090d16 !important;
        overflow-y: auto !important;
    }

    body {
        margin: 0;
        padding: 0 !important;
        width: 100%;
        height: auto !important;
        min-height: 100vh;
        background: transparent !important;
        overflow-x: clip;
        overflow-y: visible !important;
    }

    .fundo-estrelado {
        position: fixed;
        inset: 0;
        z-index: 0;
        background: linear-gradient(160deg, rgba(9, 13, 22, 0.58) 0%, rgba(13, 27, 48, 0.68) 100%), url('/img/fundoestrelado.jpg') center center / cover no-repeat;
        pointer-events: none;
    }

    /* Área centralizada ocupando 100% da altura sem o topo */
    .wrapper-recuperar {
        position: relative;
        z-index: 1;
        min-height: 100svh;
        width: 100%;
    }

    /* Caixa branca seguindo o mesmo padrão visual da tela de login */
    .card-recuperar {
        max-width: 420px;
        box-shadow: 0 18px 45px rgba(0, 0, 0, 0.45);
    }

    .icone-topo {
        width: 46px;
        height: 46px;
    }

    .campo-login {
        transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }
    .campo-login:focus {
        border-color: #0d6efd !important;
        box-shadow: 0 0 0 0.22rem rgba(13, 110, 253, 0.18) !important;
    }

    .btn-enviar {
        transition: transform 0.15s ease, box-shadow 0.2s ease;
    }
    .btn-enviar:hover {
        box-shadow: 0 6px 16px rgba(13, 110, 253, 0.28);
    }
    .btn-enviar:active {
        transform: scale(0.99);
    }
</style>

<!-- Fundo estrelado fixo -->
<div class="fundo-estrelado" aria-hidden="true"></div>

<section class="d-flex align-items-center justify-content-center px-3 px-sm-4 py-4 wrapper-recuperar">
    <div class="w-100 bg-white text-dark rounded-4 p-4 p-sm-5 card-recuperar">
        <?php if ($pedidoFeito): ?>
            <!-- Estado 2: Confirmação após envio -->
            <div class="d-inline-flex align-items-center justify-content-center rounded-3 bg-success-subtle text-success mb-3 icone-topo">
                <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                    <path d="M16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0m-3.97-3.03a.75.75 0 0 0-1.08.022L7.477 9.417 5.384 7.323a.75.75 0 0 0-1.06 1.06L6.97 11.03a.75.75 0 0 0 1.079-.02l3.992-4.99a.75.75 0 0 0-.01-1.05z"/>
                </svg>
            </div>

            <h1 class="h4 fw-bold text-dark mb-2">Verifique seu e-mail</h1>

            <div class="alert alert-success border-0 rounded-3 small mb-4" role="alert">
                Se este e-mail tiver uma conta ativa, enviamos um link para redefinir a senha.
                Ele vale por 2 horas. Confira também a caixa de spam.
            </div>

            <a href="/login.php" class="btn btn-primary btn-lg w-100 rounded-3 fw-semibold fs-6 py-2 btn-enviar">
                Voltar para o login
            </a>
        <?php else: ?>
            <!-- Estado 1: Formulário de solicitação -->
            <div class="d-inline-flex align-items-center justify-content-center rounded-3 bg-primary-subtle text-primary mb-3 icone-topo">
                <svg xmlns="http://www.w3.org/2000/svg" width="21" height="21" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                    <path d="M8 1a2 2 0 0 1 2 2v4H6V3a2 2 0 0 1 2-2m3 6V3a3 3 0 0 0-6 0v4a2 2 0 0 0-2 2v5a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2M5 8h6a1 1 0 0 1 1 1v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1"/>
                </svg>
            </div>

            <h1 class="h4 fw-bold text-dark mb-1">Recuperar senha</h1>
            <p class="text-secondary small mb-4">Informe o e-mail da sua conta para receber o link de redefinição.</p>

            <form method="POST" autocomplete="off">
                <?= csrfCampo() ?>

                <div class="mb-4">
                    <label for="email" class="form-label text-uppercase text-secondary fw-semibold" style="font-size: 0.72rem; letter-spacing: 0.06em;">
                        E-mail
                    </label>
                    <input
                        type="email"
                        class="form-control form-control-lg bg-white text-dark border border-secondary-subtle rounded-3 fs-6 campo-login"
                        id="email"
                        name="email"
                        maxlength="190"
                        placeholder="seu@email.com"
                        inputmode="email"
                        required
                        autofocus
                    >
                </div>

                <button
                    type="submit"
                    class="btn btn-primary btn-lg w-100 rounded-3 fw-semibold fs-6 py-2 btn-enviar"
                    data-enviando="Enviando..."
                >
                    Enviar link
                </button>
            </form>

            <div class="text-center mt-3 pt-2">
                <a class="link-secondary small text-decoration-none d-inline-flex align-items-center gap-1" href="/login.php">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                        <path fill-rule="evenodd" d="M15 8a.5.5 0 0 0-.5-.5H2.707l3.147-3.146a.5.5 0 1 0-.708-.708l-4 4a.5.5 0 0 0 0 .708l4 4a.5.5 0 0 0 .708-.708L2.707 8.5H14.5A.5.5 0 0 0 15 8"/>
                    </svg>
                    Voltar para o login
                </a>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php include __DIR__ . '/includes/rodape.php'; ?>