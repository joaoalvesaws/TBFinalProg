<?php
// src/definir_senha.php
// Página aberta pelo link do e-mail (convite ou recuperação de senha).
// Pública: não exige login, mas exige um token válido, não usado e não expirado.

require __DIR__ . '/includes/sessao.php';
require __DIR__ . '/includes/util.php';

// Busca o token no banco (pelo hash). Devolve null se for inválido, usado,
// expirado ou se a conta estiver desativada.
function buscarToken(PDO $pdo, string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }

    $s = $pdo->prepare(
        'SELECT t.id AS token_id, t.tipo,
                u.id, u.nome, u.telefone, u.consentimento_whatsapp_em
           FROM tokens_senha t
           JOIN usuarios u ON u.id = t.usuario_id
          WHERE t.token_hash = ?
            AND t.usado_em IS NULL
            AND t.expira_em > NOW()
            AND u.ativo = 1'
    );
    $s->execute([hash('sha256', $token)]);

    return $s->fetch() ?: null;
}

$tokenRecebido = $_POST['token'] ?? $_GET['token'] ?? '';
$token         = is_string($tokenRecebido) ? $tokenRecebido : '';
$dados         = buscarToken($pdo, $token);

if ($dados && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerificar();

    $senha  = $_POST['senha']  ?? '';
    $senha2 = $_POST['senha2'] ?? '';
    $erro   = null;

    if (!is_string($senha) || !is_string($senha2)) {
        $erro = 'Dados inválidos.';
    } elseif (($msg = validarSenha($senha)) !== null) {
        $erro = $msg;
    } elseif ($senha !== $senha2) {
        $erro = 'As duas senhas não são iguais.';
    }

    if ($erro) {
        flash('danger', $erro);
    } else {
        // Consentimento de WhatsApp: só se a pessoa marcou, tem telefone e ainda não tinha aceitado
        $aceitouWhatsapp = !empty($_POST['aceita_whatsapp'])
            && !empty($dados['telefone'])
            && empty($dados['consentimento_whatsapp_em']);

        try {
            $pdo->beginTransaction();

            // Marca o token como usado de forma atômica: se outro clique já usou, rowCount() = 0
            $usar = $pdo->prepare('UPDATE tokens_senha SET usado_em = NOW() WHERE id = ? AND usado_em IS NULL');
            $usar->execute([$dados['token_id']]);

            if ($usar->rowCount() !== 1) {
                $pdo->rollBack();
                $dados = null;   // cai na tela de "link inválido"
            } else {
                $novoHash = password_hash($senha, PASSWORD_DEFAULT);

                if ($aceitouWhatsapp) {
                    $pdo->prepare('UPDATE usuarios SET senha_hash = ?, consentimento_whatsapp_em = NOW() WHERE id = ?')
                        ->execute([$novoHash, $dados['id']]);
                } else {
                    $pdo->prepare('UPDATE usuarios SET senha_hash = ? WHERE id = ?')
                        ->execute([$novoHash, $dados['id']]);
                }

                // Invalida qualquer outro link pendente desta pessoa
                $pdo->prepare('UPDATE tokens_senha SET usado_em = NOW() WHERE usuario_id = ? AND usado_em IS NULL')
                    ->execute([$dados['id']]);

                auditar($pdo, (int) $dados['id'], 'SENHA_DEFINIDA', 'usuarios', (int) $dados['id'],
                        ['origem' => $dados['tipo'], 'consentiu_whatsapp' => $aceitouWhatsapp]);

                $pdo->commit();

                flash('success', 'Senha definida! Entre com seu e-mail e a nova senha.');
                redirecionar('/login.php');
            }
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Erro ao definir senha: ' . $ex->getMessage());
            flash('danger', 'Não foi possível salvar. Tente novamente.');
        }
    }
}

$tituloPagina = 'Definir senha';
include __DIR__ . '/includes/topo.php';
?>
<style>
    /* Fundo estrelado fixo e sem bordas ao rolar no desktop e Android */
    html, body {
        margin: 0;
        padding: 0;
        width: 100%;
        min-height: 100%;
        background: transparent !important;
        overflow-x: hidden;
        overscroll-behavior: none;
    }

    .fundo-estrelado {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        min-height: 100vh;
        min-height: 100lvh;
        z-index: 0;
        background: linear-gradient(160deg, rgba(9, 13, 22, 0.58) 0%, rgba(13, 27, 48, 0.68) 100%), url('/img/fundoestrelado.jpg') center center / cover no-repeat;
        pointer-events: none;
    }

    /* Área centralizada vertical e horizontalmente */
    .wrapper-definir {
        position: relative;
        z-index: 1;
        min-height: calc(100dvh - 64px);
        width: 100%;
    }

    /* Caixa branca centralizada seguindo o padrão das telas de login e recuperação */
    .card-definir {
        max-width: 420px;
        box-shadow: 0 18px 45px rgba(0, 0, 0, 0.45);
    }

    .icone-topo {
        width: 46px;
        height: 46px;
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

    .btn-salvar {
        transition: transform 0.15s ease, box-shadow 0.2s ease;
    }
    .btn-salvar:hover {
        box-shadow: 0 6px 16px rgba(13, 110, 253, 0.28);
    }
    .btn-salvar:active {
        transform: scale(0.99);
    }
</style>

<!-- Fundo estrelado fixo -->
<div class="fundo-estrelado" aria-hidden="true"></div>

<section class="d-flex align-items-center justify-content-center px-3 px-sm-4 py-4 wrapper-definir">
    <div class="w-100 bg-white text-dark rounded-4 p-4 p-sm-5 card-definir">

    <?php if (!$dados): ?>
        <!-- Estado 1: Token inválido ou expirado -->
        <div class="d-inline-flex align-items-center justify-content-center rounded-3 bg-warning-subtle text-warning-emphasis mb-3 icone-topo">
            <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                <path d="M8.982 1.566a1.13 1.13 0 0 0-1.96 0L.165 13.233c-.457.778.091 1.767.98 1.767h13.713c.889 0 1.438-.99.98-1.767zM8 5c.535 0 .954.462.9.995l-.35 3.507a.552.552 0 0 1-1.1 0L7.1 5.995A.905.905 0 0 1 8 5m.002 6a1 1 0 1 1 0 2 1 1 0 0 1 0-2"/>
            </svg>
        </div>

        <h1 class="h4 fw-bold text-dark mb-2">Link inválido ou expirado</h1>

        <div class="alert alert-warning border-0 rounded-3 small mb-4" role="alert">
            Este link é inválido ou expirou. Solicite um novo link para definir sua senha.
        </div>

        <a href="/recuperar_senha.php" class="btn btn-primary btn-lg w-100 rounded-3 fw-semibold fs-6 py-2 btn-salvar">
            Pedir um novo link
        </a>

        <div class="text-center mt-3 pt-2">
            <a class="link-secondary small text-decoration-none" href="/login.php">
                Voltar para o login
            </a>
        </div>

    <?php else: ?>
        <!-- Estado 2: Formulário para definir nova senha -->
        <div class="d-inline-flex align-items-center justify-content-center rounded-3 bg-primary-subtle text-primary mb-3 icone-topo">
            <svg xmlns="http://www.w3.org/2000/svg" width="21" height="21" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                <path d="M0 8a4 4 0 0 1 7.465-2H14a.5.5 0 0 1 .354.146l1.5 1.5a.5.5 0 0 1 0 .708l-1.5 1.5a.5.5 0 0 1-.708 0L13 9.207l-.646.647a.5.5 0 0 1-.708 0L11 9.207l-.646.647a.5.5 0 0 1-.708 0L9 9.207l-.646.647A.5.5 0 0 1 8 10h-.535A4 4 0 0 1 0 8m4-3a3 3 0 1 0 2.712 4.285A.5.5 0 0 1 7.163 9h.63l.853-.854a.5.5 0 0 1 .708 0l.646.647.646-.647a.5.5 0 0 1 .708 0l.646.647.646-.647a.5.5 0 0 1 .708 0l.646.647.793-.793-1-1h-6.63a.5.5 0 0 1-.451-.285A3 3 0 0 0 4 5"/>
                <path d="M4 8a1 1 0 1 1-2 0 1 1 0 0 1 2 0"/>
            </svg>
        </div>

        <h1 class="h4 fw-bold text-dark mb-1">Olá, <?= e($dados['nome']) ?>!</h1>
        <p class="text-secondary small mb-4">Escolha uma senha para acessar o sistema (mínimo 8 caracteres).</p>

        <form method="POST" autocomplete="off">
            <?= csrfCampo() ?>
            <input type="hidden" name="token" value="<?= e($token) ?>">

            <div class="mb-3">
                <label for="senha" class="form-label text-uppercase text-secondary fw-semibold" style="font-size: 0.72rem; letter-spacing: 0.06em;">
                    Nova senha
                </label>
                <div class="input-group input-group-lg grupo-senha">
                    <input
                        type="password"
                        class="form-control bg-white text-dark border border-secondary-subtle border-end-0 rounded-start-3 fs-6"
                        id="senha"
                        name="senha"
                        minlength="8"
                        maxlength="72"
                        required
                        autofocus
                        autocomplete="new-password"
                    >
                    <button
                        type="button"
                        class="btn bg-white text-secondary border border-secondary-subtle border-start-0 rounded-end-3 d-flex align-items-center px-3 btn-olho"
                        data-alvo-senha="senha"
                        aria-label="Mostrar senha"
                        title="Mostrar ou ocultar senha"
                    >
                        <svg class="olho-aberto" xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                            <path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8M1.173 8a13 13 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5s3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5s-3.879-1.168-5.168-2.457A13 13 0 0 1 1.172 8z"/>
                            <path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5M4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0"/>
                        </svg>
                        <svg class="olho-fechado d-none" xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                            <path d="M13.359 11.238C15.06 9.72 16 8 16 8s-3-5.5-8-5.5a7 7 0 0 0-2.79.588l.77.771A6 6 0 0 1 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755q-.247.248-.517.486z"/>
                            <path d="M11.297 9.176a3.5 3.5 0 0 0-4.474-4.474l.823.823a2.5 2.5 0 0 1 2.829 2.829zm-2.943 1.299.822.822a3.5 3.5 0 0 1-4.474-4.474l.823.823a2.5 2.5 0 0 0 2.829 2.829"/>
                            <path d="M3.35 5.47q-.27.24-.518.487A13 13 0 0 0 1.172 8l.195.288c.335.48.83 1.12 1.465 1.755C4.121 11.332 5.881 12.5 8 12.5c.716 0 1.39-.133 2.02-.36l.77.772A7 7 0 0 1 8 13.5C3 13.5 0 8 0 8s.939-1.721 2.641-3.238l.708.709zm10.296 8.884-12-12 .708-.708 12 12z"/>
                        </svg>
                    </button>
                </div>
            </div>

            <div class="mb-3">
                <label for="senha2" class="form-label text-uppercase text-secondary fw-semibold" style="font-size: 0.72rem; letter-spacing: 0.06em;">
                    Repita a senha
                </label>
                <input
                    type="password"
                    class="form-control form-control-lg bg-white text-dark border border-secondary-subtle rounded-3 fs-6 campo-login"
                    id="senha2"
                    name="senha2"
                    minlength="8"
                    maxlength="72"
                    required
                    autocomplete="new-password"
                >
            </div>

            <?php if (!empty($dados['telefone']) && empty($dados['consentimento_whatsapp_em'])): ?>
                <div class="p-3 rounded-3 bg-light border border-secondary-subtle mb-4">
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" id="aceita_whatsapp" name="aceita_whatsapp" value="1">
                        <label class="form-check-label small text-secondary lh-sm" for="aceita_whatsapp">
                            Aceito receber avisos de escala por WhatsApp no número cadastrado.
                            Posso desistir quando quiser. Veja a
                            <a href="/privacidade.php" class="text-primary text-decoration-none" target="_blank" rel="noopener">política de privacidade</a>.
                        </label>
                    </div>
                </div>
            <?php endif; ?>

            <button
                type="submit"
                class="btn btn-primary btn-lg w-100 rounded-3 fw-semibold fs-6 py-2 mt-1 btn-salvar"
                data-enviando="Salvando..."
            >
                Salvar senha
            </button>
        </form>
    <?php endif; ?>

    </div>
</section>

<script>
    (function () {
        // Alternar visualização apenas com ícones de olho no campo Nova senha
        document.querySelectorAll('[data-alvo-senha]').forEach(function (botao) {
            botao.addEventListener('click', function () {
                const input = document.getElementById(botao.getAttribute('data-alvo-senha'));
                if (!input) return;

                const oculta = input.type === 'password';
                input.type = oculta ? 'text' : 'password';

                const olhoAberto = botao.querySelector('.olho-aberto');
                const olhoFechado = botao.querySelector('.olho-fechado');
                if (olhoAberto && olhoFechado) {
                    olhoAberto.classList.toggle('d-none', oculta);
                    olhoFechado.classList.toggle('d-none', !oculta);
                }
                botao.setAttribute('aria-label', oculta ? 'Ocultar senha' : 'Mostrar senha');
            });
        });
    })();
</script>

<?php include __DIR__ . '/includes/rodape.php'; ?>
