<?php
// src/usuarios.php
// Cadastro de pessoas. Só líder, admin da igreja e admin geral acessam.
// A pessoa NÃO recebe senha: recebe um e-mail com um link para definir a própria.
//
// Regras:
// - cada um só cadastra perfis abaixo do seu (ver perfisQuePodeCriar em util.php)
// - líder só cadastra voluntários nos departamentos que ele lidera
// - admin da igreja só mexe na própria igreja

require __DIR__ . '/includes/sessao.php';
require __DIR__ . '/includes/util.php';

$usuario          = exigirPerfil('LIDER');
$ehGeral          = $usuario['perfil'] === 'ADMIN_GERAL';
$meuNivel         = nivelPerfil($usuario['perfil']);
$perfisPermitidos = perfisQuePodeCriar($usuario);

// ---------------------------------------------------------------
// Departamentos que esta pessoa pode usar ao cadastrar
// ---------------------------------------------------------------
$sqlDeptos = 'SELECT d.id, d.nome, d.igreja_id, i.nome AS igreja
                FROM departamentos d
                JOIN igrejas i ON i.id = d.igreja_id';

if ($ehGeral) {
    $stmt = $pdo->query($sqlDeptos . ' ORDER BY i.nome, d.nome');
} elseif ($usuario['perfil'] === 'ADMIN_IGREJA') {
    $stmt = $pdo->prepare($sqlDeptos . ' WHERE d.igreja_id = ? ORDER BY d.nome');
    $stmt->execute([$usuario['igreja_id']]);
} else {   // LIDER: só os departamentos que ele lidera
    $stmt = $pdo->prepare(
        $sqlDeptos . ' JOIN departamento_usuario du ON du.departamento_id = d.id
                      WHERE du.usuario_id = ? AND du.e_lider = 1
                      ORDER BY d.nome'
    );
    $stmt->execute([$usuario['id']]);
}
$departamentos = $stmt->fetchAll();

// ---------------------------------------------------------------
// Ações (todas por POST com token CSRF)
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerificar();
    $acao = post('acao');

    // ---------- Cadastrar ----------
    if ($acao === 'criar') {
        $nome     = post('nome');
        $email    = mb_strtolower(post('email'));
        $telefone = preg_replace('/\D/', '', post('telefone'));   // só números
        $perfil   = post('perfil');
        $funcao   = post('funcao');
        $deptoId  = (int) post('departamento_id');
        $erros    = [];

        if ($nome === '' || mb_strlen($nome) > 120) {
            $erros[] = 'Informe o nome (até 120 caracteres).';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $erros[] = 'Informe um e-mail válido.';
        }
        if ($telefone !== '' && !preg_match('/^\d{10,11}$/', $telefone)) {
            $erros[] = 'Telefone inválido: use DDD + número.';
        }
        if (!in_array($perfil, $perfisPermitidos, true)) {
            $erros[] = 'Você não pode cadastrar esse perfil.';
        }
        if (mb_strlen($funcao) > 80) {
            $erros[] = 'A função pode ter até 80 caracteres.';
        }

        // O departamento escolhido precisa estar na lista que esta pessoa pode usar
        $depto = null;
        foreach ($departamentos as $d) {
            if ((int) $d['id'] === $deptoId) {
                $depto = $d;
                break;
            }
        }
        if ($deptoId > 0 && !$depto) {
            $erros[] = 'Departamento inválido.';
        }
        if (!$depto && ($usuario['perfil'] === 'LIDER' || $perfil === 'LIDER')) {
            $erros[] = 'Escolha o departamento (todo líder e todo voluntário cadastrado por líder precisa de um).';
        }

        // Igreja: admin geral escolhe; os outros usam a própria
        $igrejaId = igrejaDoContexto($pdo, $usuario, $_POST['igreja_id'] ?? 0);
        if (!$igrejaId) {
            $erros[] = $ehGeral ? 'Escolha a igreja.' : 'Sua conta não está vinculada a uma igreja.';
        } elseif ($depto && (int) $depto['igreja_id'] !== $igrejaId) {
            $erros[] = 'O departamento não pertence à igreja escolhida.';
        }

        // O e-mail já tem conta? Então não cria outra: só inclui a pessoa no departamento escolhido.
        if (!$erros) {
            $s = $pdo->prepare('SELECT id, nome, igreja_id, perfil, ativo FROM usuarios WHERE email = ?');
            $s->execute([$email]);
            $existente = $s->fetch();

            if ($existente) {
                if (!$depto || (int) $existente['igreja_id'] !== (int) $depto['igreja_id']) {
                    // Sem departamento ou de outra igreja: não revela nada sobre a conta
                    $erros[] = 'Já existe uma conta com este e-mail.';
                } elseif (nivelPerfil($existente['perfil']) >= $meuNivel) {
                    $erros[] = 'Esta pessoa já tem conta e você não pode alterar o vínculo dela.';
                } elseif (!$existente['ativo']) {
                    $erros[] = 'Esta pessoa tem conta, mas ela está desativada. Reative antes de incluí-la em outro departamento.';
                } else {
                    $ja = $pdo->prepare(
                        'SELECT 1 FROM departamento_usuario WHERE departamento_id = ? AND usuario_id = ?'
                    );
                    $ja->execute([$depto['id'], $existente['id']]);

                    if ($ja->fetchColumn()) {
                        $erros[] = $existente['nome'] . ' já faz parte deste departamento.';
                    } else {
                        $pdo->prepare(
                            'INSERT INTO departamento_usuario (departamento_id, usuario_id, funcao, e_lider)
                             VALUES (?, ?, ?, 0)'
                        )->execute([$depto['id'], $existente['id'], $funcao === '' ? null : $funcao]);

                        auditar($pdo, (int) $usuario['id'], 'USUARIO_VINCULADO_DEPARTAMENTO', 'usuarios',
                                (int) $existente['id'], ['departamento_id' => (int) $depto['id']]);

                        flash('success', $existente['nome'] . ' já tinha conta e foi incluído(a) no departamento '
                            . $depto['nome'] . '. Nenhum convite foi enviado e o perfil não mudou.');
                        redirecionar('/usuarios.php');
                        exit;
                    }
                }
            }
        }

        if ($erros) {
            foreach ($erros as $mensagem) {
                flash('danger', $mensagem);
            }
        } else {
            try {
                $pdo->beginTransaction();

                // Senha "inutilizável": ninguém consegue entrar até definir a própria pelo link
                $senhaInutil = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);

                $pdo->prepare(
                    'INSERT INTO usuarios (igreja_id, nome, email, telefone, senha_hash, perfil)
                     VALUES (?, ?, ?, ?, ?, ?)'
                )->execute([$igrejaId, $nome, $email, $telefone === '' ? null : $telefone,
                            $senhaInutil, $perfil]);
                $novoId = (int) $pdo->lastInsertId();

                if ($depto) {
                    $pdo->prepare(
                        'INSERT INTO departamento_usuario (departamento_id, usuario_id, funcao, e_lider)
                         VALUES (?, ?, ?, ?)'
                    )->execute([$depto['id'], $novoId, $funcao === '' ? null : $funcao,
                                $perfil === 'LIDER' ? 1 : 0]);
                }

                $link = enviarConviteSenha($pdo, ['id' => $novoId, 'nome' => $nome], 'CONVITE');

                auditar($pdo, (int) $usuario['id'], 'USUARIO_CRIADO', 'usuarios', $novoId,
                        ['perfil' => $perfil, 'igreja_id' => $igrejaId,
                         'departamento_id' => $depto['id'] ?? null]);

                $pdo->commit();

                flash('success', 'Pessoa cadastrada. Um convite foi colocado na fila de e-mails.');
                avisarLinkEmDesenvolvimento($link);
                redirecionar('/usuarios.php');
                exit;

            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if (($ex->errorInfo[1] ?? 0) === 1062) {   // e-mail repetido
                    flash('danger', 'Já existe uma conta com este e-mail.');
                } else {
                    error_log('Erro ao cadastrar usuário: ' . $ex->getMessage());
                    flash('danger', 'Não foi possível salvar. Tente novamente.');
                }
            }
        }

    // ---------- Reenviar convite / Ativar-desativar ----------
    } elseif ($acao === 'reenviar' || $acao === 'alternar_ativo') {
        $alvoId = (int) post('id');

        if (!podeGerenciarUsuario($pdo, $usuario, $alvoId)) {
            flash('danger', 'Você não pode gerenciar esta pessoa.');
        } else {
            $s = $pdo->prepare('SELECT id, nome, ativo FROM usuarios WHERE id = ?');
            $s->execute([$alvoId]);
            $alvo = $s->fetch();

            if (!$alvo) {
                flash('danger', 'Pessoa não encontrada.');
            } elseif ($acao === 'reenviar') {
                if (!$alvo['ativo']) {
                    flash('warning', 'Esta conta está desativada. Reative antes de reenviar o convite.');
                } else {
                    $link = enviarConviteSenha($pdo, $alvo, 'CONVITE');
                    auditar($pdo, (int) $usuario['id'], 'CONVITE_REENVIADO', 'usuarios', $alvoId);
                    flash('success', 'Novo convite colocado na fila de e-mails.');
                    avisarLinkEmDesenvolvimento($link);
                }
            } else {
                $novo = $alvo['ativo'] ? 0 : 1;
                $pdo->prepare('UPDATE usuarios SET ativo = ? WHERE id = ?')->execute([$novo, $alvoId]);
                auditar($pdo, (int) $usuario['id'], $novo ? 'USUARIO_REATIVADO' : 'USUARIO_DESATIVADO',
                        'usuarios', $alvoId);
                flash('success', $novo ? 'Conta reativada.' : 'Conta desativada.');
            }
        }
        redirecionar('/usuarios.php');
        exit;
    }
}

// ---------------------------------------------------------------
// Lista de pessoas (cada perfil vê só o seu alcance)
// ---------------------------------------------------------------
$filtroLider = $usuario['perfil'] === 'LIDER'
    ? ' AND d2.id IN (SELECT departamento_id FROM departamento_usuario WHERE usuario_id = '
      . (int) $usuario['id'] . ' AND e_lider = 1)'
    : '';

$colunas = "u.id, u.nome, u.email, u.perfil, u.ativo, i.nome AS igreja,
              (SELECT GROUP_CONCAT(
                        CONCAT(d2.nome, IF(COALESCE(du2.funcao, '') = '', '', CONCAT(' (', du2.funcao, ')')))
                        ORDER BY d2.nome SEPARATOR ', ')
                 FROM departamento_usuario du2
                 JOIN departamentos d2 ON d2.id = du2.departamento_id
                WHERE du2.usuario_id = u.id$filtroLider) AS deptos
              FROM usuarios u LEFT JOIN igrejas i ON i.id = u.igreja_id";

if ($ehGeral) {
    $stmt = $pdo->query("SELECT $colunas ORDER BY u.nome");
} elseif ($usuario['perfil'] === 'ADMIN_IGREJA') {
    $stmt = $pdo->prepare("SELECT $colunas WHERE u.igreja_id = ? ORDER BY u.nome");
    $stmt->execute([$usuario['igreja_id']]);
} else {   // LIDER: quem está em departamentos que ele lidera
    $stmt = $pdo->prepare(
        "SELECT DISTINCT $colunas
           JOIN departamento_usuario du ON du.usuario_id = u.id
          WHERE du.departamento_id IN (
                SELECT departamento_id FROM departamento_usuario
                 WHERE usuario_id = ? AND e_lider = 1)
          ORDER BY u.nome"
    );
    $stmt->execute([$usuario['id']]);
}
$pessoas = $stmt->fetchAll();
$igrejas = $ehGeral ? listarIgrejas($pdo) : [];

$abrirFormMobile = ($_SERVER['REQUEST_METHOD'] === 'POST');
$totalAtivas     = 0;
foreach ($pessoas as $p) {
    if (!empty($p['ativo'])) {
        $totalAtivas++;
    }
}

$tituloPagina = 'Pessoas';
include __DIR__ . '/includes/topo.php';
?>

<style>
    .card-kosmos {
        background: rgba(255, 255, 255, 0.98);
        box-shadow: 0 14px 34px rgba(0, 0, 0, 0.36);
    }

    .tabela-kosmos thead th {
        font-size: 0.74rem;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #64748b;
        background-color: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        padding-top: 0.8rem;
        padding-bottom: 0.8rem;
    }

    .tabela-kosmos tbody td {
        border-color: #f1f5f9;
        padding-top: 0.85rem;
        padding-bottom: 0.85rem;
    }

    .tabela-kosmos tbody tr:hover {
        background-color: #f8fafc;
    }

    .item-pessoa-mobile {
        background-color: #f8fafc;
        border: 1px solid #e2e8f0;
    }
</style>

<!-- Cabeçalho sobre o fundo estrelado -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <div class="d-flex align-items-center gap-2">
            <h1 class="h3 fw-bold text-white mb-0 texto-sombra-fundo">Pessoas</h1>
            <span class="badge bg-white text-dark rounded-pill shadow-sm">
                <?= $totalAtivas ?> ativa<?= $totalAtivas === 1 ? '' : 's' ?>
            </span>
        </div>
        <p class="text-light small mb-0 mt-1 texto-sombra-fundo">
            Cadastre voluntários, líderes e gerencie os vínculos com os departamentos.
        </p>
    </div>

    <button
        type="button"
        class="btn btn-primary btn-sm rounded-3 fw-semibold shadow-sm d-lg-none"
        data-bs-toggle="collapse"
        data-bs-target="#bloco-form-cadastro"
        aria-expanded="<?= $abrirFormMobile ? 'true' : 'false' ?>"
        aria-controls="bloco-form-cadastro"
    >
        + Cadastrar pessoa
    </button>
</div>

<div class="row g-4 align-items-start">

    <!-- Coluna 1: Formulário de cadastro -->
    <div class="col-12 col-lg-4">
        <div class="collapse d-lg-block <?= $abrirFormMobile ? 'show' : '' ?>" id="bloco-form-cadastro">
            <div class="card border-0 rounded-4 card-kosmos">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h2 class="h5 fw-bold text-dark mb-0">Cadastrar pessoa</h2>
                        <button type="button" class="btn-close d-lg-none" data-bs-toggle="collapse" data-bs-target="#bloco-form-cadastro" aria-label="Fechar"></button>
                    </div>

                    <p class="small text-secondary mb-3">
                        A pessoa recebe um e-mail com link para criar a própria senha. Se o e-mail já existir na igreja, ela apenas é incluída no departamento.
                    </p>

                    <form method="POST" autocomplete="off">
                        <?= csrfCampo() ?>
                        <input type="hidden" name="acao" value="criar">

                        <div class="mb-3">
                            <label for="nome" class="form-label small fw-semibold text-secondary">Nome completo</label>
                            <input type="text" class="form-control rounded-3" id="nome" name="nome"
                                   maxlength="120" required value="<?= antigo('nome') ?>">
                        </div>

                        <div class="mb-3">
                            <label for="email" class="form-label small fw-semibold text-secondary">E-mail</label>
                            <input type="email" class="form-control rounded-3" id="email" name="email"
                                   maxlength="190" required value="<?= antigo('email') ?>">
                        </div>

                        <div class="mb-3">
                            <label for="telefone" class="form-label small fw-semibold text-secondary">WhatsApp (opcional)</label>
                            <input type="tel" class="form-control rounded-3" id="telefone" name="telefone"
                                   data-mascara="telefone" placeholder="(49) 99999-9999"
                                   value="<?= antigo('telefone') ?>">
                            <div class="form-text small">
                                Avisos por WhatsApp só são enviados após autorização da própria pessoa.
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="perfil" class="form-label small fw-semibold text-secondary">Perfil</label>
                            <select class="form-select rounded-3" id="perfil" name="perfil" required>
                                <?php foreach ($perfisPermitidos as $p): ?>
                                    <option value="<?= e($p) ?>" <?= post('perfil') === $p ? 'selected' : '' ?>>
                                        <?= e(ROTULOS_PERFIL[$p]) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <?php if ($ehGeral): ?>
                            <div class="mb-3">
                                <label for="igreja_id" class="form-label small fw-semibold text-secondary">Igreja</label>
                                <select class="form-select rounded-3" id="igreja_id" name="igreja_id" required>
                                    <option value="">Escolha a igreja...</option>
                                    <?php foreach ($igrejas as $i): ?>
                                        <option value="<?= (int) $i['id'] ?>"
                                            <?= (int) ($_POST['igreja_id'] ?? 0) === (int) $i['id'] ? 'selected' : '' ?>>
                                            <?= e($i['nome']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>

                        <div class="mb-3">
                            <label for="departamento_id" class="form-label small fw-semibold text-secondary">
                                Departamento<?= $usuario['perfil'] === 'LIDER' ? '' : ' (obrigatório para líder)' ?>
                            </label>
                            <select class="form-select rounded-3" id="departamento_id" name="departamento_id"
                                    <?= $usuario['perfil'] === 'LIDER' ? 'required' : '' ?>>
                                <option value="">Nenhum</option>
                                <?php foreach ($departamentos as $d): ?>
                                    <option value="<?= (int) $d['id'] ?>"
                                            data-igreja-id="<?= (int) $d['igreja_id'] ?>"
                                        <?= (int) post('departamento_id') === (int) $d['id'] ? 'selected' : '' ?>>
                                        <?= e($ehGeral ? $d['igreja'] . ' - ' . $d['nome'] : $d['nome']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-4">
                            <label for="funcao" class="form-label small fw-semibold text-secondary">Função no departamento (opcional)</label>
                            <input type="text" class="form-control rounded-3" id="funcao" name="funcao"
                                   maxlength="80" placeholder="ex.: Violão, Recepção"
                                   value="<?= antigo('funcao') ?>">
                        </div>

                        <button type="submit" class="btn btn-primary rounded-3 fw-semibold w-100 py-2" data-enviando="Salvando...">
                            Cadastrar pessoa
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Coluna 2: Lista de Pessoas -->
    <div class="col-12 col-lg-8">
        <div class="card border-0 rounded-4 card-kosmos">
            <div class="card-body p-3 p-sm-4">

                <!-- Barra de busca -->
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div class="flex-grow-1">
                        <input
                            type="search"
                            id="busca-pessoas"
                            class="form-control rounded-3"
                            data-filtro="#tabela-pessoas"
                            placeholder="Buscar por nome, e-mail ou departamento..."
                        >
                    </div>
                </div>

                <?php if (!$pessoas): ?>
                    <div class="p-4 rounded-3 bg-light text-center text-secondary small">
                        Nenhuma pessoa cadastrada ainda.
                    </div>
                <?php else: ?>

                    <!-- Visão Desktop (Tabela limpa dentro do cartão branco) -->
                    <div class="table-responsive d-none d-md-block">
                        <table class="table tabela-kosmos align-middle mb-0" id="tabela-pessoas">
                            <thead>
                                <tr>
                                    <th>Pessoa</th>
                                    <th>Perfil</th>
                                    <th>Departamentos</th>
                                    <?php if ($ehGeral): ?><th>Igreja</th><?php endif; ?>
                                    <th>Situação</th>
                                    <th class="text-end">Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pessoas as $p): ?>
                                    <?php $podeGerenciar = nivelPerfil($p['perfil']) < $meuNivel; ?>
                                    <tr class="<?= $p['ativo'] ? '' : 'opacity-75' ?>">
                                        <td>
                                            <div class="fw-bold text-dark"><?= e($p['nome']) ?></div>
                                            <div class="small text-secondary"><?= e($p['email']) ?></div>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-dark border fw-normal">
                                                <?= e(ROTULOS_PERFIL[$p['perfil']] ?? $p['perfil']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <small class="text-secondary"><?= e($p['deptos'] ?? '') ?: '—' ?></small>
                                        </td>
                                        <?php if ($ehGeral): ?>
                                            <td><small class="text-secondary"><?= e($p['igreja'] ?? '—') ?></small></td>
                                        <?php endif; ?>
                                        <td>
                                            <?php if ($p['ativo']): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill">Ativa</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill">Desativada</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($podeGerenciar): ?>
                                                <div class="d-flex flex-wrap gap-1 justify-content-end">
                                                    <?php if ($p['ativo']): ?>
                                                        <a href="/usuario_editar.php?id=<?= (int) $p['id'] ?>"
                                                           class="btn btn-sm btn-outline-primary rounded-3">
                                                            Editar
                                                        </a>
                                                        <form method="POST" class="d-inline">
                                                            <?= csrfCampo() ?>
                                                            <input type="hidden" name="acao" value="reenviar">
                                                            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-secondary rounded-3"
                                                                    data-confirma="Enviar um novo convite por e-mail para esta pessoa?">
                                                                Reenviar
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                    <form method="POST" class="d-inline">
                                                        <?= csrfCampo() ?>
                                                        <input type="hidden" name="acao" value="alternar_ativo">
                                                        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                                        <button type="submit"
                                                                class="btn btn-sm rounded-3 <?= $p['ativo'] ? 'btn-outline-danger' : 'btn-outline-success' ?>"
                                                                <?= $p['ativo'] ? 'data-confirma="Desativar esta conta? A pessoa não conseguirá mais entrar."' : '' ?>>
                                                            <?= $p['ativo'] ? 'Desativar' : 'Reativar' ?>
                                                        </button>
                                                    </form>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Visão Mobile (Cartões compactos sem rolagem lateral) -->
                    <div class="d-md-none d-flex flex-column gap-2" id="lista-pessoas-mobile">
                        <?php foreach ($pessoas as $p): ?>
                            <?php
                            $podeGerenciar = nivelPerfil($p['perfil']) < $meuNivel;
                            $textoBusca = mb_strtolower($p['nome'] . ' ' . $p['email'] . ' ' . ($p['deptos'] ?? '') . ' ' . ($p['igreja'] ?? ''));
                            ?>
                            <div class="p-3 rounded-3 item-pessoa-mobile <?= $p['ativo'] ? '' : 'opacity-75' ?>"
                                 data-busca="<?= e($textoBusca) ?>">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                    <div class="min-w-0">
                                        <div class="fw-bold text-dark text-truncate"><?= e($p['nome']) ?></div>
                                        <div class="small text-secondary text-truncate"><?= e($p['email']) ?></div>
                                    </div>
                                    <?php if ($p['ativo']): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill flex-shrink-0">Ativa</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill flex-shrink-0">Desativada</span>
                                    <?php endif; ?>
                                </div>

                                <div class="d-flex flex-wrap align-items-center gap-1 mt-2 mb-2">
                                    <span class="badge bg-white text-dark border fw-normal">
                                        <?= e(ROTULOS_PERFIL[$p['perfil']] ?? $p['perfil']) ?>
                                    </span>
                                    <?php if ($ehGeral && !empty($p['igreja'])): ?>
                                        <span class="badge bg-light text-secondary border fw-normal">
                                            <?= e($p['igreja']) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <?php if (!empty($p['deptos'])): ?>
                                    <div class="small text-secondary mb-2">
                                        <?= e($p['deptos']) ?>
                                    </div>
                                <?php endif; ?>

                                <?php if ($podeGerenciar): ?>
                                    <div class="d-flex flex-wrap gap-2 pt-2 border-top border-light-subtle">
                                        <?php if ($p['ativo']): ?>
                                            <a href="/usuario_editar.php?id=<?= (int) $p['id'] ?>"
                                               class="btn btn-sm btn-outline-primary rounded-3 flex-fill">
                                                Editar
                                            </a>
                                            <form method="POST" class="flex-fill">
                                                <?= csrfCampo() ?>
                                                <input type="hidden" name="acao" value="reenviar">
                                                <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-secondary rounded-3 w-100"
                                                        data-confirma="Enviar um novo convite por e-mail para esta pessoa?">
                                                    Reenviar convite
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="POST" class="<?= $p['ativo'] ? 'w-100' : 'flex-fill' ?>">
                                            <?= csrfCampo() ?>
                                            <input type="hidden" name="acao" value="alternar_ativo">
                                            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                            <button type="submit"
                                                    class="btn btn-sm rounded-3 w-100 <?= $p['ativo'] ? 'btn-outline-danger' : 'btn-outline-success' ?>"
                                                    <?= $p['ativo'] ? 'data-confirma="Desativar esta conta? A pessoa não conseguirá mais entrar."' : '' ?>>
                                                <?= $p['ativo'] ? 'Desativar' : 'Reativar' ?>
                                            </button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                <?php endif; ?>
            </div>
        </div>
    </div>

</div>

<script>
(function () {
    // Sincroniza a busca instantânea com os cartões mobile
    const campoBusca = document.getElementById('busca-pessoas');
    const itensMobile = document.querySelectorAll('#lista-pessoas-mobile .item-pessoa-mobile');

    if (campoBusca && itensMobile.length > 0) {
        campoBusca.addEventListener('input', function () {
            const termo = campoBusca.value.trim().toLowerCase();
            itensMobile.forEach(function (card) {
                const conteudo = card.getAttribute('data-busca') || '';
                card.style.display = termo === '' || conteudo.includes(termo) ? '' : 'none';
            });
        });
    }

    // Para ADMIN_GERAL: filtra os departamentos automaticamente ao escolher a igreja
    const selectIgreja = document.getElementById('igreja_id');
    const selectDepto = document.getElementById('departamento_id');

    if (selectIgreja && selectDepto) {
        function filtrarDepartamentosPorIgreja() {
            const igrejaEscolhida = selectIgreja.value;
            Array.from(selectDepto.options).forEach(function (opt) {
                if (opt.value === '') return;
                const igrejaOpt = opt.getAttribute('data-igreja-id') || '';
                const visivel = igrejaEscolhida === '' || igrejaOpt === igrejaEscolhida;
                opt.hidden = !visivel;
                if (!visivel && opt.selected) {
                    selectDepto.value = '';
                }
            });
        }

        selectIgreja.addEventListener('change', filtrarDepartamentosPorIgreja);
        filtrarDepartamentosPorIgreja();
    }
})();
</script>

<?php include __DIR__ . '/includes/rodape.php'; ?>