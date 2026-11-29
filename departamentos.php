<?php
// src/departamentos.php
// Cadastro de departamentos. Admin da igreja (só da própria igreja) e admin geral.
// Ações: cadastrar, editar o nome, apagar escalas e excluir.

require __DIR__ . '/includes/sessao.php';
require __DIR__ . '/includes/util.php';
require __DIR__ . '/includes/limpeza.php';

$usuario = exigirPerfil('ADMIN_IGREJA');
$ehGeral = $usuario['perfil'] === 'ADMIN_GERAL';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerificar();

    // ----- Editar o nome de um departamento -----
    if (post('acao') === 'editar') {
        $depId    = (int) post('id');
        $novoNome = post('nome');

        $s = $pdo->prepare('SELECT id, nome, igreja_id FROM departamentos WHERE id = ?');
        $s->execute([$depId]);
        $dep = $s->fetch();

        if (!$dep || !podeAcessarIgreja($usuario, (int) $dep['igreja_id'])) {
            flash('danger', 'Departamento não encontrado.');
        } elseif ($novoNome === '' || mb_strlen($novoNome) > 120) {
            flash('danger', 'Informe o nome do departamento (até 120 caracteres).');
        } elseif ($novoNome === $dep['nome']) {
            flash('warning', 'O nome continua o mesmo. Nada foi alterado.');
        } else {
            try {
                $pdo->prepare('UPDATE departamentos SET nome = ? WHERE id = ?')->execute([$novoNome, $depId]);
                auditar($pdo, (int) $usuario['id'], 'DEPARTAMENTO_EDITADO', 'departamentos', $depId,
                        ['nome_anterior' => $dep['nome'], 'nome_novo' => $novoNome]);
                flash('success', 'Departamento renomeado para "' . $novoNome . '".');
            } catch (PDOException $ex) {
                if (($ex->errorInfo[1] ?? 0) === 1062) {
                    flash('danger', 'Já existe um departamento com esse nome nesta igreja.');
                } else {
                    error_log('Erro ao editar departamento: ' . $ex->getMessage());
                    flash('danger', 'Não foi possível salvar a alteração.');
                }
            }
        }
        redirecionar('/departamentos.php');
    }

    // ----- Apagar as escalas de um departamento -----
    if (post('acao') === 'apagar_escalas') {
        $depId         = (int) post('id');
        $apenasFuturas = post('escopo') === 'futuras';

        $s = $pdo->prepare('SELECT id, nome, igreja_id FROM departamentos WHERE id = ?');
        $s->execute([$depId]);
        $dep = $s->fetch();

        if (!$dep || !podeAcessarIgreja($usuario, (int) $dep['igreja_id'])) {
            flash('danger', 'Departamento não encontrado.');
        } else {
            try {
                $pdo->beginTransaction();
                $apagadas = limpezaApagarEscalas($pdo, $depId, $apenasFuturas);
                auditar($pdo, (int) $usuario['id'], 'ESCALAS_APAGADAS', 'departamentos', $depId,
                        ['escopo' => $apenasFuturas ? 'futuras' : 'todas', 'quantidade' => $apagadas]);
                $pdo->commit();

                flash($apagadas > 0 ? 'success' : 'warning',
                    $apagadas > 0
                        ? $apagadas . ' escala(s) de "' . $dep['nome'] . '" apagada(s).'
                        : 'Não havia escalas para apagar.');
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Erro ao apagar escalas: ' . $ex->getMessage());
                flash('danger', 'Não foi possível apagar. Nada foi alterado.');
                if (($config['ambiente'] ?? '') === 'desenvolvimento') {
                    flash('info', 'Detalhe técnico (só aparece em desenvolvimento): ' . $ex->getMessage());
                }
            }
        }
        redirecionar('/departamentos.php');
    }

    // ----- Excluir departamento (só sem escalas) -----
    if (post('acao') === 'excluir') {
        $depId = (int) post('id');

        $s = $pdo->prepare('SELECT id, nome, igreja_id FROM departamentos WHERE id = ?');
        $s->execute([$depId]);
        $dep = $s->fetch();

        if (!$dep || !podeAcessarIgreja($usuario, (int) $dep['igreja_id'])) {
            flash('danger', 'Departamento não encontrado.');
        } else {
            $s = $pdo->prepare('SELECT COUNT(*) FROM escalas WHERE departamento_id = ?');
            $s->execute([$depId]);
            $totalEscalas = (int) $s->fetchColumn();

            if ($totalEscalas > 0) {
                flash('danger', 'Apague primeiro as escalas de "' . $dep['nome'] . '" (' . $totalEscalas
                    . ' escala(s)). Use o botão "Apagar todas as escalas" e depois exclua o departamento.');
            } else {
                try {
                    $pdo->beginTransaction();
                    limpezaExcluirDepartamento($pdo, $depId);
                    auditar($pdo, (int) $usuario['id'], 'DEPARTAMENTO_EXCLUIDO', 'departamentos', $depId,
                            ['nome' => $dep['nome'], 'igreja_id' => (int) $dep['igreja_id']]);
                    $pdo->commit();
                    flash('success', 'Departamento "' . $dep['nome'] . '" excluído.');
                } catch (PDOException $ex) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Erro ao excluir departamento: ' . $ex->getMessage());
                    flash('danger', 'Não foi possível excluir. Nada foi alterado.');
                    if (($config['ambiente'] ?? '') === 'desenvolvimento') {
                        flash('info', 'Detalhe técnico (só aparece em desenvolvimento): ' . $ex->getMessage());
                    }
                }
            }
        }
        redirecionar('/departamentos.php');
    }

    // ----- Cadastrar departamento -----
    $nome     = post('nome');
    $igrejaId = igrejaDoContexto($pdo, $usuario, $_POST['igreja_id'] ?? 0);

    if (!$igrejaId) {
        flash('danger', 'Escolha a igreja.');
    } elseif ($nome === '' || mb_strlen($nome) > 120) {
        flash('danger', 'Informe o nome do departamento (até 120 caracteres).');
    } else {
        try {
            $pdo->prepare('INSERT INTO departamentos (igreja_id, nome) VALUES (?, ?)')
                ->execute([$igrejaId, $nome]);
            auditar($pdo, (int) $usuario['id'], 'DEPARTAMENTO_CRIADO', 'departamentos',
                    (int) $pdo->lastInsertId(), ['nome' => $nome, 'igreja_id' => $igrejaId]);
            flash('success', 'Departamento cadastrado.');
            redirecionar('/departamentos.php');
        } catch (PDOException $ex) {
            if (($ex->errorInfo[1] ?? 0) === 1062) {
                flash('danger', 'Já existe um departamento com esse nome nesta igreja.');
            } else {
                error_log('Erro ao criar departamento: ' . $ex->getMessage());
                flash('danger', 'Não foi possível salvar. Tente novamente.');
            }
        }
    }
}

// Lista: admin geral vê todas as igrejas; admin da igreja vê só a sua
$sql = 'SELECT d.id, d.nome, i.nome AS igreja,
               (SELECT COUNT(*) FROM departamento_usuario du WHERE du.departamento_id = d.id) AS membros,
               (SELECT COUNT(*) FROM escalas es WHERE es.departamento_id = d.id) AS escalas,
               (SELECT COUNT(*) FROM escalas es2
                  JOIN eventos ev2 ON ev2.id = es2.evento_id
                 WHERE es2.departamento_id = d.id
                   AND TIMESTAMP(ev2.data, ev2.hora_fim) >= NOW()) AS escalas_futuras
          FROM departamentos d
          JOIN igrejas i ON i.id = d.igreja_id';
if ($ehGeral) {
    $stmt = $pdo->query($sql . ' ORDER BY i.nome, d.nome');
} else {
    $stmt = $pdo->prepare($sql . ' WHERE d.igreja_id = ? ORDER BY d.nome');
    $stmt->execute([$usuario['igreja_id']]);
}
$departamentos = $stmt->fetchAll();
$igrejas = $ehGeral ? listarIgrejas($pdo) : [];

$abrirFormMobile    = ($_SERVER['REQUEST_METHOD'] === 'POST' && post('acao') === '');
$totalDepartamentos = count($departamentos);

$tituloPagina = 'Departamentos';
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

    .item-lista-mobile {
        background-color: #f8fafc;
        border: 1px solid #e2e8f0;
    }
</style>

<!-- Cabeçalho sobre o fundo estrelado -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <div class="d-flex align-items-center gap-2">
            <h1 class="h3 fw-bold text-white mb-0 texto-sombra-fundo">Departamentos</h1>
            <span class="badge bg-white text-dark rounded-pill shadow-sm">
                <?= $totalDepartamentos ?> cadastrado<?= $totalDepartamentos === 1 ? '' : 's' ?>
            </span>
        </div>
        <p class="text-light small mb-0 mt-1 texto-sombra-fundo">
            Organize as equipes de serviço, acompanhe membros e gerencie escalas vinculadas.
        </p>
    </div>

    <button
        type="button"
        class="btn btn-primary btn-sm rounded-3 fw-semibold shadow-sm d-lg-none"
        data-bs-toggle="collapse"
        data-bs-target="#bloco-form-departamento"
        aria-expanded="<?= $abrirFormMobile ? 'true' : 'false' ?>"
        aria-controls="bloco-form-departamento"
    >
        + Cadastrar departamento
    </button>
</div>

<div class="row g-4 align-items-start">

    <!-- Coluna 1: Formulário de cadastro -->
    <div class="col-12 col-lg-4">
        <div class="collapse d-lg-block <?= $abrirFormMobile ? 'show' : '' ?>" id="bloco-form-departamento">
            <div class="card border-0 rounded-4 card-kosmos">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h2 class="h5 fw-bold text-dark mb-0">Cadastrar departamento</h2>
                        <button type="button" class="btn-close d-lg-none" data-bs-toggle="collapse" data-bs-target="#bloco-form-departamento" aria-label="Fechar"></button>
                    </div>

                    <p class="small text-secondary mb-3">
                        Crie grupos de ministério ou áreas de atuação (ex.: Louvor, Recepção, Mídia) para vincular voluntários.
                    </p>

                    <form method="POST" autocomplete="off">
                        <?= csrfCampo() ?>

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

                        <div class="mb-4">
                            <label for="nome" class="form-label small fw-semibold text-secondary">Nome (ex.: Louvor, Recepção)</label>
                            <input type="text" class="form-control rounded-3" id="nome" name="nome"
                                   maxlength="120" required value="<?= antigo('nome') ?>">
                        </div>

                        <button type="submit" class="btn btn-primary rounded-3 fw-semibold w-100 py-2" data-enviando="Salvando...">
                            Cadastrar departamento
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Coluna 2: Lista de departamentos -->
    <div class="col-12 col-lg-8">
        <div class="card border-0 rounded-4 card-kosmos">
            <div class="card-body p-3 p-sm-4">

                <!-- Barra de busca -->
                <div class="mb-3">
                    <input
                        type="search"
                        id="busca-departamentos"
                        class="form-control rounded-3"
                        data-filtro="#tabela-departamentos"
                        placeholder="Buscar por departamento ou igreja..."
                    >
                </div>

                <?php if (!$departamentos): ?>
                    <div class="p-4 rounded-3 bg-light text-center text-secondary small">
                        Nenhum departamento cadastrado ainda.
                    </div>
                <?php else: ?>

                    <!-- Visão Desktop -->
                    <div class="table-responsive d-none d-md-block">
                        <table class="table tabela-kosmos align-middle mb-0" id="tabela-departamentos">
                            <thead>
                                <tr>
                                    <th>Departamento</th>
                                    <?php if ($ehGeral): ?><th>Igreja</th><?php endif; ?>
                                    <th>Pessoas</th>
                                    <th>Escalas</th>
                                    <th class="text-end">Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($departamentos as $d): ?>
                                    <?php
                                    $qtdMembros = (int) $d['membros'];
                                    $qtdEscalas = (int) $d['escalas'];
                                    $qtdFuturas = (int) $d['escalas_futuras'];
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="fw-bold text-dark"><?= e($d['nome']) ?></div>
                                        </td>
                                        <?php if ($ehGeral): ?>
                                            <td>
                                                <span class="badge bg-light text-dark border fw-normal">
                                                    <?= e($d['igreja']) ?>
                                                </span>
                                            </td>
                                        <?php endif; ?>
                                        <td>
                                            <span class="badge bg-light text-dark border rounded-pill">
                                                <?= $qtdMembros ?>
                                            </span>
                                        </td>
                                        <td class="text-nowrap">
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill">
                                                <?= $qtdEscalas ?>
                                            </span>
                                            <?php if ($qtdFuturas > 0): ?>
                                                <div class="small text-secondary mt-1">
                                                    <?= $qtdFuturas ?> futura<?= $qtdFuturas === 1 ? '' : 's' ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <div class="d-flex flex-wrap gap-1 justify-content-end">
                                                <button type="button" class="btn btn-sm btn-outline-primary rounded-3"
                                                        data-bs-toggle="collapse"
                                                        data-bs-target="#editar-dep-desk-<?= (int) $d['id'] ?>"
                                                        aria-expanded="false">
                                                    Editar
                                                </button>

                                                <?php if ($qtdFuturas > 0): ?>
                                                    <form method="POST" class="d-inline">
                                                        <?= csrfCampo() ?>
                                                        <input type="hidden" name="acao" value="apagar_escalas">
                                                        <input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                                                        <button type="submit" name="escopo" value="futuras"
                                                                class="btn btn-sm btn-outline-warning rounded-3"
                                                                data-confirma="Apagar as <?= $qtdFuturas ?> escala(s) futuras de <?= e($d['nome']) ?>? O histórico passado continua.">
                                                            Apagar futuras
                                                        </button>
                                                    </form>
                                                <?php endif; ?>

                                                <?php if ($qtdEscalas > 0): ?>
                                                    <form method="POST" class="d-inline">
                                                        <?= csrfCampo() ?>
                                                        <input type="hidden" name="acao" value="apagar_escalas">
                                                        <input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                                                        <button type="submit" name="escopo" value="todas"
                                                                class="btn btn-sm btn-outline-danger rounded-3"
                                                                data-confirma="Apagar TODAS as <?= $qtdEscalas ?> escala(s) de <?= e($d['nome']) ?>, inclusive o histórico? Não dá para desfazer.">
                                                            Apagar todas
                                                        </button>
                                                    </form>
                                                <?php endif; ?>

                                                <form method="POST" class="d-inline">
                                                    <?= csrfCampo() ?>
                                                    <input type="hidden" name="acao" value="excluir">
                                                    <input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-danger rounded-3"
                                                            <?= $qtdEscalas > 0 ? 'disabled' : '' ?>
                                                            data-confirma="Excluir o departamento <?= e($d['nome']) ?>? As <?= $qtdMembros ?> pessoa(s) continuam cadastradas, mas saem dele.">
                                                        Excluir
                                                    </button>
                                                </form>
                                            </div>

                                            <?php if ($qtdEscalas > 0): ?>
                                                <div class="small text-secondary mt-1">
                                                    Apague as escalas antes de excluir.
                                                </div>
                                            <?php endif; ?>

                                            <!-- Campo de edição inline -->
                                            <div class="collapse mt-2" id="editar-dep-desk-<?= (int) $d['id'] ?>">
                                                <form method="POST" class="d-flex gap-1 justify-content-end" autocomplete="off">
                                                    <?= csrfCampo() ?>
                                                    <input type="hidden" name="acao" value="editar">
                                                    <input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                                                    <input type="text" name="nome" class="form-control form-control-sm rounded-3"
                                                           style="max-width: 15rem;" maxlength="120" required
                                                           value="<?= e($d['nome']) ?>" aria-label="Novo nome do departamento">
                                                    <button type="submit" class="btn btn-sm btn-primary rounded-3">Salvar</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Visão Mobile -->
                    <div class="d-md-none d-flex flex-column gap-2" id="lista-departamentos-mobile">
                        <?php foreach ($departamentos as $d): ?>
                            <?php
                            $qtdMembros = (int) $d['membros'];
                            $qtdEscalas = (int) $d['escalas'];
                            $qtdFuturas = (int) $d['escalas_futuras'];
                            $textoBusca = mb_strtolower($d['nome'] . ' ' . ($d['igreja'] ?? ''));
                            ?>
                            <div class="p-3 rounded-3 item-lista-mobile" data-busca="<?= e($textoBusca) ?>">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                    <div class="fw-bold text-dark"><?= e($d['nome']) ?></div>
                                    <span class="badge bg-light text-dark border rounded-pill flex-shrink-0">
                                        <?= $qtdMembros ?> pessoa<?= $qtdMembros === 1 ? '' : 's' ?>
                                    </span>
                                </div>

                                <div class="d-flex flex-wrap align-items-center gap-1 mt-1 mb-2">
                                    <?php if ($ehGeral): ?>
                                        <span class="badge bg-white text-dark border fw-normal">
                                            <?= e($d['igreja']) ?>
                                        </span>
                                    <?php endif; ?>
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill">
                                        <?= $qtdEscalas ?> escala<?= $qtdEscalas === 1 ? '' : 's' ?>
                                        <?= $qtdFuturas > 0 ? " ($qtdFuturas futuras)" : '' ?>
                                    </span>
                                </div>

                                <div class="d-flex flex-wrap gap-2 pt-2 border-top border-light-subtle">
                                    <button type="button" class="btn btn-sm btn-outline-primary rounded-3 flex-fill"
                                            data-bs-toggle="collapse"
                                            data-bs-target="#editar-dep-mob-<?= (int) $d['id'] ?>"
                                            aria-expanded="false">
                                        Editar
                                    </button>

                                    <?php if ($qtdFuturas > 0): ?>
                                        <form method="POST" class="flex-fill">
                                            <?= csrfCampo() ?>
                                            <input type="hidden" name="acao" value="apagar_escalas">
                                            <input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                                            <button type="submit" name="escopo" value="futuras"
                                                    class="btn btn-sm btn-outline-warning rounded-3 w-100"
                                                    data-confirma="Apagar as <?= $qtdFuturas ?> escala(s) futuras de <?= e($d['nome']) ?>? O histórico passado continua.">
                                                Apagar futuras
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($qtdEscalas > 0): ?>
                                        <form method="POST" class="flex-fill">
                                            <?= csrfCampo() ?>
                                            <input type="hidden" name="acao" value="apagar_escalas">
                                            <input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                                            <button type="submit" name="escopo" value="todas"
                                                    class="btn btn-sm btn-outline-danger rounded-3 w-100"
                                                    data-confirma="Apagar TODAS as <?= $qtdEscalas ?> escala(s) de <?= e($d['nome']) ?>, inclusive o histórico? Não dá para desfazer.">
                                                Apagar todas
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <form method="POST" class="w-100">
                                        <?= csrfCampo() ?>
                                        <input type="hidden" name="acao" value="excluir">
                                        <input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger rounded-3 w-100"
                                                <?= $qtdEscalas > 0 ? 'disabled' : '' ?>
                                                data-confirma="Excluir o departamento <?= e($d['nome']) ?>? As <?= $qtdMembros ?> pessoa(s) continuam cadastradas, mas saem dele.">
                                            Excluir departamento
                                        </button>
                                    </form>
                                </div>

                                <?php if ($qtdEscalas > 0): ?>
                                    <div class="small text-secondary mt-1">
                                        Apague as escalas antes de excluir.
                                    </div>
                                <?php endif; ?>

                                <div class="collapse mt-2" id="editar-dep-mob-<?= (int) $d['id'] ?>">
                                    <form method="POST" class="d-flex gap-1" autocomplete="off">
                                        <?= csrfCampo() ?>
                                        <input type="hidden" name="acao" value="editar">
                                        <input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                                        <input type="text" name="nome" class="form-control form-control-sm rounded-3"
                                               maxlength="120" required
                                               value="<?= e($d['nome']) ?>" aria-label="Novo nome do departamento">
                                        <button type="submit" class="btn btn-sm btn-primary rounded-3">Salvar</button>
                                    </form>
                                </div>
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
    const campoBusca  = document.getElementById('busca-departamentos');
    const itensMobile = document.querySelectorAll('#lista-departamentos-mobile .item-lista-mobile');

    if (campoBusca && itensMobile.length > 0) {
        campoBusca.addEventListener('input', function () {
            const termo = campoBusca.value.trim().toLowerCase();
            itensMobile.forEach(function (card) {
                const conteudo = card.getAttribute('data-busca') || '';
                card.style.display = termo === '' || conteudo.includes(termo) ? '' : 'none';
            });
        });
    }
})();
</script>

<?php include __DIR__ . '/includes/rodape.php'; ?>