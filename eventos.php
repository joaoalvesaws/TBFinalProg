<?php
// eventos.php
// Eventos (cultos, reuniões...) para os quais o líder monta a escala.
// Líder, admin da igreja e admin geral. Cada um só enxerga a própria igreja
// (o admin geral escolhe a igreja ao cadastrar).
// Só o admin geral vê, em cada evento, quem é o responsável por cada função.

require __DIR__ . '/includes/sessao.php';
require __DIR__ . '/includes/util.php';

$usuario = exigirPerfil('LIDER');
$ehGeral = $usuario['perfil'] === 'ADMIN_GERAL';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerificar();
    $acao = post('acao');

    // ---------- Cadastrar ----------
    if ($acao === 'criar') {
        $nome       = post('nome');
        $data       = post('data');
        $horaInicio = post('hora_inicio');
        $horaFim    = post('hora_fim');
        $igrejaId   = igrejaDoContexto($pdo, $usuario, $_POST['igreja_id'] ?? 0);
        $erros      = [];

        if (!$igrejaId) {
            $erros[] = $ehGeral ? 'Escolha a igreja.' : 'Sua conta não está vinculada a uma igreja.';
        }
        if ($nome === '' || mb_strlen($nome) > 120) {
            $erros[] = 'Informe o nome do evento (até 120 caracteres).';
        }
        if (!dataValida($data)) {
            $erros[] = 'Data inválida.';
        } elseif ($data < date('Y-m-d')) {
            $erros[] = 'A data do evento não pode estar no passado.';
        }
        if (!horaValida($horaInicio) || !horaValida($horaFim)) {
            $erros[] = 'Informe o horário de início e de fim.';
        } elseif ($horaFim <= $horaInicio) {
            $erros[] = 'O horário de fim precisa ser depois do início (evento no mesmo dia).';
        }

        if ($erros) {
            foreach ($erros as $mensagem) {
                flash('danger', $mensagem);
            }
        } else {
            $pdo->prepare(
                'INSERT INTO eventos (igreja_id, nome, data, hora_inicio, hora_fim)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([$igrejaId, $nome, $data, $horaInicio, $horaFim]);

            auditar($pdo, (int) $usuario['id'], 'EVENTO_CRIADO', 'eventos',
                    (int) $pdo->lastInsertId(),
                    ['nome' => $nome, 'data' => $data, 'igreja_id' => $igrejaId]);
            flash('success', 'Evento cadastrado.');
            redirecionar('/eventos.php');
        }

    // ---------- Editar (apenas nome, data e horário) ----------
    } elseif ($acao === 'editar') {
        $id         = (int) post('id');
        $nome       = post('nome');
        $data       = post('data');
        $horaInicio = post('hora_inicio');
        $horaFim    = post('hora_fim');

        $s = $pdo->prepare('SELECT id, igreja_id FROM eventos WHERE id = ?');
        $s->execute([$id]);
        $evento = $s->fetch();

        if (!$evento || !podeAcessarIgreja($usuario, (int) $evento['igreja_id'])) {
            flash('danger', 'Evento não encontrado.');
        } elseif ($nome === '' || mb_strlen($nome) > 120) {
            flash('danger', 'Informe o nome do evento (até 120 caracteres).');
        } elseif (!dataValida($data)) {
            flash('danger', 'Data inválida.');
        } elseif (!horaValida($horaInicio) || !horaValida($horaFim)) {
            flash('danger', 'Informe o horário de início e de fim.');
        } elseif ($horaFim <= $horaInicio) {
            flash('danger', 'O horário de fim precisa ser depois do horário de início.');
        } else {
            $pdo->prepare(
                'UPDATE eventos
                    SET nome = ?,
                        data = ?,
                        hora_inicio = ?,
                        hora_fim = ?
                  WHERE id = ?'
            )->execute([$nome, $data, $horaInicio, $horaFim, $id]);

            auditar($pdo, (int) $usuario['id'], 'EVENTO_EDITADO', 'eventos', $id);
            flash('success', 'Evento atualizado.');
        }
        redirecionar('/eventos.php');

    // ---------- Excluir (só se ninguém foi escalado) ----------
    } elseif ($acao === 'excluir') {
        $eventoId = (int) post('id');

        $s = $pdo->prepare('SELECT id, nome, igreja_id FROM eventos WHERE id = ?');
        $s->execute([$eventoId]);
        $evento = $s->fetch();

        if (!$evento || !podeAcessarIgreja($usuario, (int) $evento['igreja_id'])) {
            flash('danger', 'Evento não encontrado.');
        } else {
            $c = $pdo->prepare('SELECT COUNT(*) FROM escalas WHERE evento_id = ?');
            $c->execute([$eventoId]);

            if ((int) $c->fetchColumn() > 0) {
                flash('warning', 'Este evento já tem pessoas escaladas. Remova as escalas antes de excluir.');
            } else {
                $pdo->prepare('DELETE FROM eventos WHERE id = ?')->execute([$eventoId]);
                auditar($pdo, (int) $usuario['id'], 'EVENTO_EXCLUIDO', 'eventos', $eventoId,
                        ['nome' => $evento['nome']]);
                flash('success', 'Evento excluído.');
            }
        }
        redirecionar('/eventos.php');
    }
}

// Próximos eventos (a partir de hoje)
$sql = 'SELECT e.id, e.nome, e.data, e.hora_inicio, e.hora_fim, i.nome AS igreja,
               (SELECT COUNT(*) FROM escalas s WHERE s.evento_id = e.id) AS pessoas
          FROM eventos e
          JOIN igrejas i ON i.id = e.igreja_id
         WHERE e.data >= CURDATE()';
if ($ehGeral) {
    $stmt = $pdo->query($sql . ' ORDER BY e.data, e.hora_inicio');
} else {
    $stmt = $pdo->prepare($sql . ' AND e.igreja_id = ? ORDER BY e.data, e.hora_inicio');
    $stmt->execute([$usuario['igreja_id']]);
}
$eventos = $stmt->fetchAll();
$igrejas = $ehGeral ? listarIgrejas($pdo) : [];

// ---------------------------------------------------------------
// SÓ O ADMIN GERAL: quem é o responsável por cada função de cada evento
// ---------------------------------------------------------------
$porEvento = [];
$lideres   = [];

$rotuloStatus = [
    'RASCUNHO' => ['Rascunho',   'secondary'],
    'ENVIADA'  => ['Publicada',  'primary'],
    'ACEITA'   => ['Confirmada', 'success'],
];

if ($ehGeral && $eventos) {
    $eventoIds = array_map(fn($linha) => (int) $linha['id'], $eventos);
    $marcas    = implode(',', array_fill(0, count($eventoIds), '?'));

    $stmt = $pdo->prepare(
        "SELECT es.evento_id, es.departamento_id, d.nome AS departamento,
                es.funcao, es.status, u.nome AS pessoa
           FROM escalas es
           JOIN departamentos d ON d.id = es.departamento_id
           JOIN usuarios u      ON u.id = es.usuario_id
          WHERE es.evento_id IN ($marcas)
          ORDER BY d.nome, es.funcao, u.nome"
    );
    $stmt->execute($eventoIds);

    $depIds = [];
    foreach ($stmt->fetchAll() as $r) {
        $eventoDaLinha = (int) $r['evento_id'];
        $depDaLinha    = (int) $r['departamento_id'];
        $porEvento[$eventoDaLinha][$depDaLinha]['nome']      = $r['departamento'];
        $porEvento[$eventoDaLinha][$depDaLinha]['pessoas'][] = $r;
        $depIds[$depDaLinha] = true;
    }

    if ($depIds) {
        $depLista  = array_keys($depIds);
        $marcasDep = implode(',', array_fill(0, count($depLista), '?'));

        $stmt = $pdo->prepare(
            "SELECT du.departamento_id, u.nome
               FROM departamento_usuario du
               JOIN usuarios u ON u.id = du.usuario_id
              WHERE du.e_lider = 1 AND u.ativo = 1
                AND du.departamento_id IN ($marcasDep)
              ORDER BY u.nome"
        );
        $stmt->execute($depLista);
        foreach ($stmt->fetchAll() as $r) {
            $lideres[(int) $r['departamento_id']][] = $r['nome'];
        }
    }
}

$abrirFormMobile = ($_SERVER['REQUEST_METHOD'] === 'POST' && post('acao') === 'criar');
$totalEventos    = count($eventos);

$tituloPagina = 'Eventos';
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
            <h1 class="h3 fw-bold text-white mb-0 texto-sombra-fundo">Eventos</h1>
            <span class="badge bg-white text-dark rounded-pill shadow-sm">
                <?= $totalEventos ?> agendado<?= $totalEventos === 1 ? '' : 's' ?>
            </span>
        </div>
        <p class="text-light small mb-0 mt-1 texto-sombra-fundo">
            Gerencie cultos, ensaios e reuniões futuros para montagem das escalas.
        </p>
    </div>

    <button
        type="button"
        class="btn btn-primary btn-sm rounded-3 fw-semibold shadow-sm d-lg-none"
        data-bs-toggle="collapse"
        data-bs-target="#bloco-form-evento"
        aria-expanded="<?= $abrirFormMobile ? 'true' : 'false' ?>"
        aria-controls="bloco-form-evento"
    >
        + Cadastrar evento
    </button>
</div>

<div class="row g-4 align-items-start">

    <!-- Coluna 1: Formulário de cadastro -->
    <div class="col-12 col-lg-4">
        <div class="collapse d-lg-block <?= $abrirFormMobile ? 'show' : '' ?>" id="bloco-form-evento">
            <div class="card border-0 rounded-4 card-kosmos">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h2 class="h5 fw-bold text-dark mb-0">Cadastrar evento</h2>
                        <button type="button" class="btn-close d-lg-none" data-bs-toggle="collapse" data-bs-target="#bloco-form-evento" aria-label="Fechar"></button>
                    </div>

                    <p class="small text-secondary mb-3">
                        Cadastre eventos avulsos ou extraordinários. Para cultos semanais recorrentes, utilize Eventos padrão.
                    </p>

                    <form method="POST" autocomplete="off">
                        <?= csrfCampo() ?>
                        <input type="hidden" name="acao" value="criar">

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
                            <label for="nome" class="form-label small fw-semibold text-secondary">Nome (ex.: Culto de domingo)</label>
                            <input type="text" class="form-control rounded-3" id="nome" name="nome"
                                   maxlength="120" required value="<?= antigo('nome') ?>">
                        </div>

                        <div class="mb-3">
                            <label for="data" class="form-label small fw-semibold text-secondary">Data</label>
                            <input type="date" class="form-control rounded-3" id="data" name="data"
                                   min="<?= e(date('Y-m-d')) ?>" required value="<?= antigo('data') ?>">
                        </div>

                        <div class="row g-2 mb-4">
                            <div class="col-6">
                                <label for="hora_inicio" class="form-label small fw-semibold text-secondary">Início</label>
                                <input type="time" class="form-control rounded-3" id="hora_inicio" name="hora_inicio"
                                       required value="<?= antigo('hora_inicio') ?>">
                            </div>
                            <div class="col-6">
                                <label for="hora_fim" class="form-label small fw-semibold text-secondary">Fim</label>
                                <input type="time" class="form-control rounded-3" id="hora_fim" name="hora_fim"
                                       required value="<?= antigo('hora_fim') ?>">
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary rounded-3 fw-semibold w-100 py-2" data-enviando="Salvando...">
                            Cadastrar evento
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Coluna 2: Lista de eventos futuros -->
    <div class="col-12 col-lg-8">
        <div class="card border-0 rounded-4 card-kosmos">
            <div class="card-body p-3 p-sm-4">

                <!-- Barra de busca -->
                <div class="mb-3">
                    <input
                        type="search"
                        id="busca-eventos"
                        class="form-control rounded-3"
                        data-filtro="#tabela-eventos"
                        placeholder="Buscar por evento, data ou igreja..."
                    >
                </div>

                <?php if (!$eventos): ?>
                    <div class="p-4 rounded-3 bg-light text-center text-secondary small">
                        Nenhum evento futuro cadastrado.
                    </div>
                <?php else: ?>

                    <!-- Visão Desktop -->
                    <div class="table-responsive d-none d-md-block">
                        <table class="table tabela-kosmos align-middle mb-0" id="tabela-eventos">
                            <thead>
                                <tr>
                                    <th>Data e horário</th>
                                    <th>Evento</th>
                                    <?php if ($ehGeral): ?><th>Igreja</th><?php endif; ?>
                                    <th>Escalados</th>
                                    <?php if ($ehGeral): ?><th>Responsáveis</th><?php endif; ?>
                                    <th class="text-end">Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($eventos as $ev): ?>
                                    <?php
                                    $dataFormatada = date('d/m/Y', strtotime($ev['data']));
                                    $horaIni       = substr($ev['hora_inicio'], 0, 5);
                                    $horaFim       = substr($ev['hora_fim'], 0, 5);
                                    $qtdPessoas    = (int) $ev['pessoas'];
                                    ?>
                                    <tr>
                                        <td class="text-nowrap">
                                            <div class="fw-bold text-dark"><?= e($dataFormatada) ?></div>
                                            <div class="small text-secondary"><?= e($horaIni) ?> às <?= e($horaFim) ?></div>
                                        </td>
                                        <td>
                                            <div class="fw-bold text-dark"><?= e($ev['nome']) ?></div>
                                        </td>
                                        <?php if ($ehGeral): ?>
                                            <td>
                                                <span class="badge bg-light text-dark border fw-normal">
                                                    <?= e($ev['igreja']) ?>
                                                </span>
                                            </td>
                                        <?php endif; ?>
                                        <td>
                                            <?php if ($qtdPessoas > 0): ?>
                                                <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill">
                                                    <?= $qtdPessoas ?> pessoa<?= $qtdPessoas === 1 ? '' : 's' ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-light text-secondary border rounded-pill">
                                                    0
                                                </span>
                                            <?php endif; ?>
                                        </td>

                                        <?php if ($ehGeral): ?>
                                            <td>
                                                <?php $departamentos = $porEvento[(int) $ev['id']] ?? []; ?>
                                                <?php if (!$departamentos): ?>
                                                    <span class="small text-secondary">—</span>
                                                <?php else: ?>
                                                    <details>
                                                        <summary class="small fw-semibold text-primary" style="cursor: pointer;">
                                                            Ver responsáveis
                                                        </summary>
                                                        <?php foreach ($departamentos as $depId => $d): ?>
                                                            <div class="small mt-2">
                                                                <strong class="text-dark"><?= e($d['nome']) ?></strong>
                                                                <span class="text-secondary">
                                                                    · Líder: <?= e(isset($lideres[$depId]) ? implode(', ', $lideres[$depId]) : 'sem líder definido') ?>
                                                                </span>
                                                                <ul class="list-unstyled mb-0 ms-2 mt-1">
                                                                    <?php foreach ($d['pessoas'] as $p): ?>
                                                                        <?php $rotulo = $rotuloStatus[$p['status']] ?? [$p['status'], 'secondary']; ?>
                                                                        <li class="mb-1">
                                                                            <?= e($p['funcao'] ?: '-') ?>: <?= e($p['pessoa']) ?>
                                                                            <span class="badge text-bg-<?= e($rotulo[1]) ?>"><?= e($rotulo[0]) ?></span>
                                                                        </li>
                                                                    <?php endforeach; ?>
                                                                </ul>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </details>
                                                <?php endif; ?>
                                            </td>
                                        <?php endif; ?>

                                        <td class="text-end text-nowrap">
                                            <?php if ($qtdPessoas === 0): ?>
                                                <div class="d-flex flex-wrap gap-1 justify-content-end">
                                                    <button
                                                        type="button"
                                                        class="btn btn-sm btn-outline-primary rounded-3"
                                                        data-id="<?= (int) $ev['id'] ?>"
                                                        data-nome="<?= e($ev['nome']) ?>"
                                                        data-data="<?= e($ev['data']) ?>"
                                                        data-inicio="<?= e($horaIni) ?>"
                                                        data-fim="<?= e($horaFim) ?>"
                                                        onclick="editarEvento(this)"
                                                    >
                                                        Editar
                                                    </button>
                                                    <form method="POST" class="d-inline">
                                                        <?= csrfCampo() ?>
                                                        <input type="hidden" name="acao" value="excluir">
                                                        <input type="hidden" name="id" value="<?= (int) $ev['id'] ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger rounded-3"
                                                                data-confirma="Excluir este evento?">
                                                            Excluir
                                                        </button>
                                                    </form>
                                                </div>
                                            <?php else: ?>
                                                <span class="small text-secondary" title="Remova as escalas deste evento antes de editar ou excluir">
                                                    Com escala
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Visão Mobile -->
                    <div class="d-md-none d-flex flex-column gap-2" id="lista-eventos-mobile">
                        <?php foreach ($eventos as $ev): ?>
                            <?php
                            $dataFormatada = date('d/m/Y', strtotime($ev['data']));
                            $horaIni       = substr($ev['hora_inicio'], 0, 5);
                            $horaFim       = substr($ev['hora_fim'], 0, 5);
                            $qtdPessoas    = (int) $ev['pessoas'];
                            $textoBusca    = mb_strtolower($ev['nome'] . ' ' . $dataFormatada . ' ' . ($ev['igreja'] ?? ''));
                            ?>
                            <div class="p-3 rounded-3 item-lista-mobile" data-busca="<?= e($textoBusca) ?>">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                    <div class="fw-bold text-dark"><?= e($ev['nome']) ?></div>
                                    <?php if ($qtdPessoas > 0): ?>
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill flex-shrink-0">
                                            <?= $qtdPessoas ?> escalado<?= $qtdPessoas === 1 ? '' : 's' ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-secondary border rounded-pill flex-shrink-0">
                                            0 escalados
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <div class="small text-secondary mb-2">
                                    <?= e($dataFormatada) ?> · <?= e($horaIni) ?> às <?= e($horaFim) ?>
                                </div>

                                <?php if ($ehGeral): ?>
                                    <div class="mb-2">
                                        <span class="badge bg-white text-dark border fw-normal">
                                            <?= e($ev['igreja']) ?>
                                        </span>
                                    </div>

                                    <?php $departamentos = $porEvento[(int) $ev['id']] ?? []; ?>
                                    <?php if ($departamentos): ?>
                                        <details class="mb-2">
                                            <summary class="small fw-semibold text-primary">Ver responsáveis</summary>
                                            <?php foreach ($departamentos as $depId => $d): ?>
                                                <div class="small mt-2">
                                                    <strong class="text-dark"><?= e($d['nome']) ?></strong>
                                                    <span class="text-secondary">
                                                        · Líder: <?= e(isset($lideres[$depId]) ? implode(', ', $lideres[$depId]) : 'sem líder') ?>
                                                    </span>
                                                    <ul class="list-unstyled mb-0 ms-2 mt-1">
                                                        <?php foreach ($d['pessoas'] as $p): ?>
                                                            <?php $rotulo = $rotuloStatus[$p['status']] ?? [$p['status'], 'secondary']; ?>
                                                            <li class="mb-1">
                                                                <?= e($p['funcao'] ?: '-') ?>: <?= e($p['pessoa']) ?>
                                                                <span class="badge text-bg-<?= e($rotulo[1]) ?>"><?= e($rotulo[0]) ?></span>
                                                            </li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                </div>
                                            <?php endforeach; ?>
                                        </details>
                                    <?php endif; ?>
                                <?php endif; ?>

                                <?php if ($qtdPessoas === 0): ?>
                                    <div class="d-flex gap-2 pt-2 border-top border-light-subtle">
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-primary rounded-3 flex-fill"
                                            data-id="<?= (int) $ev['id'] ?>"
                                            data-nome="<?= e($ev['nome']) ?>"
                                            data-data="<?= e($ev['data']) ?>"
                                            data-inicio="<?= e($horaIni) ?>"
                                            data-fim="<?= e($horaFim) ?>"
                                            onclick="editarEvento(this)"
                                        >
                                            Editar
                                        </button>
                                        <form method="POST" class="flex-fill">
                                            <?= csrfCampo() ?>
                                            <input type="hidden" name="acao" value="excluir">
                                            <input type="hidden" name="id" value="<?= (int) $ev['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger rounded-3 w-100"
                                                    data-confirma="Excluir este evento?">
                                                Excluir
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

<!-- Modal de Edição -->
<div class="modal fade" id="modalEditarEvento" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 rounded-4 shadow">
            <form method="POST" autocomplete="off">
                <?= csrfCampo() ?>
                <input type="hidden" name="acao" value="editar">
                <input type="hidden" name="id" id="editar_id">

                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold text-dark">Editar evento</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label for="editar_nome" class="form-label small fw-semibold text-secondary">Nome</label>
                        <input type="text" class="form-control rounded-3" name="nome" id="editar_nome" maxlength="120" required>
                    </div>

                    <div class="mb-3">
                        <label for="editar_data" class="form-label small fw-semibold text-secondary">Data</label>
                        <input type="date" class="form-control rounded-3" name="data" id="editar_data" required>
                    </div>

                    <div class="row g-2">
                        <div class="col-6">
                            <label for="editar_inicio" class="form-label small fw-semibold text-secondary">Início</label>
                            <input type="time" class="form-control rounded-3" name="hora_inicio" id="editar_inicio" required>
                        </div>
                        <div class="col-6">
                            <label for="editar_fim" class="form-label small fw-semibold text-secondary">Fim</label>
                            <input type="time" class="form-control rounded-3" name="hora_fim" id="editar_fim" required>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary rounded-3 fw-semibold">Salvar alterações</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editarEvento(btn) {
    document.getElementById('editar_id').value     = btn.getAttribute('data-id') || '';
    document.getElementById('editar_nome').value   = btn.getAttribute('data-nome') || '';
    document.getElementById('editar_data').value   = btn.getAttribute('data-data') || '';
    document.getElementById('editar_inicio').value = btn.getAttribute('data-inicio') || '';
    document.getElementById('editar_fim').value    = btn.getAttribute('data-fim') || '';

    new bootstrap.Modal(document.getElementById('modalEditarEvento')).show();
}

(function () {
    const campoBusca  = document.getElementById('busca-eventos');
    const itensMobile = document.querySelectorAll('#lista-eventos-mobile .item-lista-mobile');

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