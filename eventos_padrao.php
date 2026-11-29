<?php
// src/eventos_padrao.php
// Cultos padrão: o administrador define UMA vez os cultos que se repetem
// (ex.: domingo 10h, quarta 19h30, sábado 9h). O botão "Gerar eventos" cria
// todos os eventos de um período de uma vez, sem duplicar os que já existem.

require __DIR__ . '/includes/sessao.php';
require __DIR__ . '/includes/util.php';

$usuario = exigirPerfil('ADMIN_IGREJA');
$ehGeral = $usuario['perfil'] === 'ADMIN_GERAL';

const MAX_DIAS_GERACAO = 180;

$diasSemana = ['Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira',
               'Quinta-feira', 'Sexta-feira', 'Sábado'];

function horaPadraoValida(string $hora): bool
{
    return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora);
}

function buscarPadrao(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM eventos_padrao WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

// ---------------------------------------------------------------
// Ações (todas por POST com token CSRF)
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerificar();
    $acao = post('acao');

    // ---------- Cadastrar um culto padrão ----------
    if ($acao === 'criar_padrao') {
        $nome     = post('nome');
        $dia      = post('dia_semana');
        $inicio   = post('hora_inicio');
        $fim      = post('hora_fim');
        $igrejaId = igrejaDoContexto($pdo, $usuario, $_POST['igreja_id'] ?? 0);
        $erros    = [];

        if (!$igrejaId) {
            $erros[] = $ehGeral ? 'Escolha a igreja.' : 'Sua conta não está vinculada a uma igreja.';
        }
        if ($nome === '' || mb_strlen($nome) > 120) {
            $erros[] = 'Informe o nome do evento (até 120 caracteres).';
        }
        if (!ctype_digit($dia) || (int) $dia > 6) {
            $erros[] = 'Escolha o dia da semana.';
        }
        if (!horaPadraoValida($inicio) || !horaPadraoValida($fim)) {
            $erros[] = 'Informe o horário de início e de fim.';
        } elseif ($fim <= $inicio) {
            $erros[] = 'O horário de fim deve ser depois do início. Para evento que passa da meia-noite, cadastre o evento manualmente.';
        }

        if ($erros) {
            foreach ($erros as $mensagem) {
                flash('danger', $mensagem);
            }
        } else {
            try {
                $pdo->prepare(
                    'INSERT INTO eventos_padrao (igreja_id, nome, dia_semana, hora_inicio, hora_fim)
                     VALUES (?, ?, ?, ?, ?)'
                )->execute([$igrejaId, $nome, (int) $dia, $inicio . ':00', $fim . ':00']);

                auditar($pdo, (int) $usuario['id'], 'EVENTO_PADRAO_CRIADO', 'eventos_padrao',
                        (int) $pdo->lastInsertId(),
                        ['nome' => $nome, 'dia_semana' => (int) $dia, 'igreja_id' => $igrejaId]);

                flash('success', 'Evento padrão cadastrado.');
                redirecionar('/eventos_padrao.php');
            } catch (PDOException $ex) {
                if (($ex->errorInfo[1] ?? 0) === 1062) {
                    flash('danger', 'Já existe um culto padrão com esse nome, dia e horário.');
                } else {
                    error_log('Erro ao criar culto padrão: ' . $ex->getMessage());
                    flash('danger', 'Não foi possível salvar. Tente novamente.');
                }
            }
        }

    // ---------- Ativar/desativar ou remover um culto padrão ----------
    } elseif ($acao === 'alternar_padrao' || $acao === 'remover_padrao') {
        $padrao = buscarPadrao($pdo, (int) post('id'));

        if (!$padrao || !podeAcessarIgreja($usuario, (int) $padrao['igreja_id'])) {
            flash('danger', 'Evento padrão não encontrado.');
        } elseif ($acao === 'alternar_padrao') {
            $novo = $padrao['ativo'] ? 0 : 1;
            $pdo->prepare('UPDATE eventos_padrao SET ativo = ? WHERE id = ?')->execute([$novo, $padrao['id']]);
            auditar($pdo, (int) $usuario['id'], $novo ? 'EVENTO_PADRAO_ATIVADO' : 'EVENTO_PADRAO_DESATIVADO',
                    'eventos_padrao', (int) $padrao['id']);
            flash('success', $novo ? 'Evento padrão ativado.' : 'Evento padrão desativado.');
        } else {
            $pdo->prepare('DELETE FROM eventos_padrao WHERE id = ?')->execute([$padrao['id']]);
            auditar($pdo, (int) $usuario['id'], 'EVENTO_PADRAO_REMOVIDO', 'eventos_padrao',
                    (int) $padrao['id'], ['nome' => $padrao['nome']]);
            flash('success', 'Evento padrão removido. Os eventos já gerados continuam.');
        }
        redirecionar('/eventos_padrao.php');

    // ---------- Gerar os eventos de um período ----------
    } elseif ($acao === 'gerar') {
        $igrejaId = igrejaDoContexto($pdo, $usuario, $_POST['igreja_id'] ?? 0);
        $inicio   = post('data_inicio');
        $fim      = post('data_fim');
        $hoje     = date('Y-m-d');
        $erros    = [];

        if (!$igrejaId) {
            $erros[] = $ehGeral ? 'Escolha a igreja.' : 'Sua conta não está vinculada a uma igreja.';
        }
        if (!dataValida($inicio) || !dataValida($fim)) {
            $erros[] = 'Informe as datas de início e de fim.';
        } else {
            if ($inicio < $hoje) {
                $inicio = $hoje;
            }
            if ($fim < $inicio) {
                $erros[] = 'A data final não pode ser anterior à inicial (nem estar no passado).';
            } elseif ((new DateTimeImmutable($inicio))->diff(new DateTimeImmutable($fim))->days > MAX_DIAS_GERACAO) {
                $erros[] = 'Escolha um período de no máximo ' . MAX_DIAS_GERACAO . ' dias.';
            }
        }

        $padroes = [];
        if (!$erros) {
            $stmt = $pdo->prepare('SELECT * FROM eventos_padrao WHERE igreja_id = ? AND ativo = 1');
            $stmt->execute([$igrejaId]);
            foreach ($stmt->fetchAll() as $p) {
                $padroes[(int) $p['dia_semana']][] = $p;
            }
            if (!$padroes) {
                $erros[] = 'Esta igreja não tem nenhum evento padrão ativo. Cadastre ao menos um.';
            }
        }

        if ($erros) {
            foreach ($erros as $mensagem) {
                flash('danger', $mensagem);
            }
        } else {
            $criados    = 0;
            $jaExistiam = 0;

            try {
                $pdo->beginTransaction();

                $existe = $pdo->prepare(
                    'SELECT 1 FROM eventos WHERE igreja_id = ? AND nome = ? AND data = ? LIMIT 1'
                );
                $inserir = $pdo->prepare(
                    'INSERT INTO eventos (igreja_id, nome, data, hora_inicio, hora_fim)
                     VALUES (?, ?, ?, ?, ?)'
                );

                $dia    = new DateTimeImmutable($inicio);
                $limite = new DateTimeImmutable($fim);

                while ($dia <= $limite) {
                    $dataSql = $dia->format('Y-m-d');

                    foreach ($padroes[(int) $dia->format('w')] ?? [] as $p) {
                        $existe->execute([$igrejaId, $p['nome'], $dataSql]);
                        $achou = (bool) $existe->fetchColumn();
                        $existe->closeCursor();

                        if ($achou) {
                            $jaExistiam++;
                            continue;
                        }

                        $inserir->execute([$igrejaId, $p['nome'], $dataSql, $p['hora_inicio'], $p['hora_fim']]);
                        $criados++;
                    }

                    $dia = $dia->modify('+1 day');
                }

                auditar($pdo, (int) $usuario['id'], 'EVENTOS_GERADOS', 'igrejas', $igrejaId, [
                    'periodo'     => [$inicio, $fim],
                    'criados'     => $criados,
                    'ja_existiam' => $jaExistiam,
                ]);

                $pdo->commit();
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Erro ao gerar eventos: ' . $ex->getMessage());
                flash('danger', 'Não foi possível gerar os eventos. Nada foi criado. Tente novamente.');
                redirecionar('/eventos_padrao.php');
            }

            if ($criados === 0) {
                flash('warning', 'Nenhum evento novo: todos os eventos desse período já existiam.');
            } else {
                $texto = $criados . ' evento(s) criado(s) de ' . date('d/m/Y', strtotime($inicio))
                       . ' a ' . date('d/m/Y', strtotime($fim)) . '.';
                if ($jaExistiam > 0) {
                    $texto .= ' ' . $jaExistiam . ' já existia(m) e foi(ram) mantido(s).';
                }
                flash('success', $texto);
            }
            redirecionar('/eventos_padrao.php');
        }
    }
}

// ---------------------------------------------------------------
// Dados da tela
// ---------------------------------------------------------------
$sql = 'SELECT p.id, p.nome, p.dia_semana, p.hora_inicio, p.hora_fim, p.ativo, i.nome AS igreja
          FROM eventos_padrao p
          JOIN igrejas i ON i.id = p.igreja_id';

if ($ehGeral) {
    $stmt = $pdo->query($sql . ' ORDER BY i.nome, p.dia_semana, p.hora_inicio');
} else {
    $stmt = $pdo->prepare($sql . ' WHERE p.igreja_id = ? ORDER BY p.dia_semana, p.hora_inicio');
    $stmt->execute([$usuario['igreja_id']]);
}
$padroes = $stmt->fetchAll();
$igrejas = $ehGeral ? listarIgrejas($pdo) : [];

$periodoInicio = date('Y-m-d');
$periodoFim    = date('Y-m-d', strtotime('+90 days'));

$abrirFormMobile = ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(post('acao'), ['criar_padrao', 'gerar'], true));
$totalAtivos     = 0;
foreach ($padroes as $p) {
    if (!empty($p['ativo'])) {
        $totalAtivos++;
    }
}

$tituloPagina = 'Eventos padrão';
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
            <h1 class="h3 fw-bold text-white mb-0 texto-sombra-fundo">Eventos padrão</h1>
            <span class="badge bg-white text-dark rounded-pill shadow-sm">
                <?= $totalAtivos ?> ativo<?= $totalAtivos === 1 ? '' : 's' ?>
            </span>
        </div>
        <p class="text-light small mb-0 mt-1 texto-sombra-fundo">
            Cadastre uma vez os eventos semanais e gere a agenda de vários meses com um clique.
        </p>
    </div>

    <button
        type="button"
        class="btn btn-primary btn-sm rounded-3 fw-semibold shadow-sm d-lg-none"
        data-bs-toggle="collapse"
        data-bs-target="#bloco-forms-padrao"
        aria-expanded="<?= $abrirFormMobile ? 'true' : 'false' ?>"
        aria-controls="bloco-forms-padrao"
    >
        + Novo padrão / Gerar
    </button>
</div>

<div class="row g-4 align-items-start">

    <!-- Coluna 1: Cadastrar evento padrão e gerar eventos -->
    <div class="col-12 col-lg-5">
        <div class="collapse d-lg-block <?= $abrirFormMobile ? 'show' : '' ?>" id="bloco-forms-padrao">

            <div class="card border-0 rounded-4 card-kosmos mb-4">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h2 class="h5 fw-bold text-dark mb-0">1. Cadastrar evento padrão</h2>
                        <button type="button" class="btn-close d-lg-none" data-bs-toggle="collapse" data-bs-target="#bloco-forms-padrao" aria-label="Fechar"></button>
                    </div>

                    <form method="POST" autocomplete="off">
                        <?= csrfCampo() ?>
                        <input type="hidden" name="acao" value="criar_padrao">

                        <?php if ($ehGeral): ?>
                            <div class="mb-3">
                                <label for="padrao_igreja" class="form-label small fw-semibold text-secondary">Igreja</label>
                                <select class="form-select rounded-3" id="padrao_igreja" name="igreja_id" required>
                                    <option value="">Escolha a igreja...</option>
                                    <?php foreach ($igrejas as $i): ?>
                                        <option value="<?= (int) $i['id'] ?>"><?= e($i['nome']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>

                        <div class="mb-3">
                            <label for="nome" class="form-label small fw-semibold text-secondary">Nome (ex.: Culto de Domingo)</label>
                            <input type="text" class="form-control rounded-3" id="nome" name="nome"
                                   maxlength="120" required value="<?= antigo('nome') ?>">
                        </div>

                        <div class="mb-3">
                            <label for="dia_semana" class="form-label small fw-semibold text-secondary">Dia da semana</label>
                            <select class="form-select rounded-3" id="dia_semana" name="dia_semana" required>
                                <option value="">Escolha...</option>
                                <?php foreach ($diasSemana as $numero => $rotulo): ?>
                                    <option value="<?= (int) $numero ?>"><?= e($rotulo) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="row g-2 mb-4">
                            <div class="col-6">
                                <label for="hora_inicio" class="form-label small fw-semibold text-secondary">Início</label>
                                <input type="time" class="form-control rounded-3" id="hora_inicio" name="hora_inicio" required>
                            </div>
                            <div class="col-6">
                                <label for="hora_fim" class="form-label small fw-semibold text-secondary">Fim</label>
                                <input type="time" class="form-control rounded-3" id="hora_fim" name="hora_fim" required>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary rounded-3 fw-semibold w-100 py-2" data-enviando="Salvando...">
                            Cadastrar evento padrão
                        </button>
                    </form>
                </div>
            </div>

            <div class="card border-0 rounded-4 card-kosmos">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold text-dark mb-2">2. Gerar eventos do período</h2>
                    <p class="small text-secondary mb-3">
                        Cria um evento para cada padrão <strong>ativo</strong> no período. Eventos com o mesmo nome na mesma data não são duplicados e datas passadas são ignoradas.
                    </p>

                    <form method="POST" data-intervalo-datas>
                        <?= csrfCampo() ?>
                        <input type="hidden" name="acao" value="gerar">

                        <?php if ($ehGeral): ?>
                            <div class="mb-3">
                                <label for="gerar_igreja" class="form-label small fw-semibold text-secondary">Igreja</label>
                                <select class="form-select rounded-3" id="gerar_igreja" name="igreja_id" required>
                                    <option value="">Escolha a igreja...</option>
                                    <?php foreach ($igrejas as $i): ?>
                                        <option value="<?= (int) $i['id'] ?>"><?= e($i['nome']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label for="data_inicio" class="form-label small fw-semibold text-secondary">De</label>
                                <input type="date" class="form-control rounded-3" id="data_inicio" name="data_inicio"
                                       value="<?= e($periodoInicio) ?>" required>
                            </div>
                            <div class="col-6">
                                <label for="data_fim" class="form-label small fw-semibold text-secondary">Até</label>
                                <input type="date" class="form-control rounded-3" id="data_fim" name="data_fim"
                                       value="<?= e($periodoFim) ?>" required>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-success rounded-3 fw-semibold w-100 py-2"
                                data-enviando="Gerando eventos..."
                                data-confirma="Criar os eventos dos eventos padrão ativos neste período?">
                            Gerar eventos
                        </button>
                        <div class="form-text small text-center mt-2">
                            Período de no máximo <?= (int) MAX_DIAS_GERACAO ?> dias.
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </div>

    <!-- Coluna 2: Lista de eventos padrão -->
    <div class="col-12 col-lg-7">
        <div class="card border-0 rounded-4 card-kosmos">
            <div class="card-body p-3 p-sm-4">

                <!-- Barra de busca -->
                <div class="mb-3">
                    <input
                        type="search"
                        id="busca-padroes"
                        class="form-control rounded-3"
                        data-filtro="#tabela-padroes"
                        placeholder="Buscar por evento, dia da semana ou igreja..."
                    >
                </div>

                <?php if (!$padroes): ?>
                    <div class="p-4 rounded-3 bg-light text-center text-secondary small">
                        Nenhum evento padrão cadastrado ainda.
                    </div>
                <?php else: ?>

                    <!-- Visão Desktop -->
                    <div class="table-responsive d-none d-md-block">
                        <table class="table tabela-kosmos align-middle mb-0" id="tabela-padroes">
                            <thead>
                                <tr>
                                    <th>Evento</th>
                                    <th>Dia e horário</th>
                                    <?php if ($ehGeral): ?><th>Igreja</th><?php endif; ?>
                                    <th>Situação</th>
                                    <th class="text-end">Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($padroes as $p): ?>
                                    <?php
                                    $rotuloDia = $diasSemana[(int) $p['dia_semana']] ?? '-';
                                    $horaIni   = substr($p['hora_inicio'], 0, 5);
                                    $horaFim   = substr($p['hora_fim'], 0, 5);
                                    ?>
                                    <tr class="<?= $p['ativo'] ? '' : 'opacity-75' ?>">
                                        <td>
                                            <div class="fw-bold text-dark"><?= e($p['nome']) ?></div>
                                        </td>
                                        <td class="text-nowrap">
                                            <div class="fw-semibold text-dark"><?= e($rotuloDia) ?></div>
                                            <div class="small text-secondary"><?= e($horaIni) ?> às <?= e($horaFim) ?></div>
                                        </td>
                                        <?php if ($ehGeral): ?>
                                            <td>
                                                <span class="badge bg-light text-dark border fw-normal">
                                                    <?= e($p['igreja']) ?>
                                                </span>
                                            </td>
                                        <?php endif; ?>
                                        <td>
                                            <?php if ($p['ativo']): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill">Ativo</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill">Desativado</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <div class="d-flex flex-wrap gap-1 justify-content-end">
                                                <form method="POST" class="d-inline">
                                                    <?= csrfCampo() ?>
                                                    <input type="hidden" name="acao" value="alternar_padrao">
                                                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-secondary rounded-3">
                                                        <?= $p['ativo'] ? 'Desativar' : 'Ativar' ?>
                                                    </button>
                                                </form>
                                                <form method="POST" class="d-inline">
                                                    <?= csrfCampo() ?>
                                                    <input type="hidden" name="acao" value="remover_padrao">
                                                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger rounded-3"
                                                            data-confirma="Remover este evento padrão? Os eventos já gerados continuam.">
                                                        Remover
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Visão Mobile -->
                    <div class="d-md-none d-flex flex-column gap-2" id="lista-padroes-mobile">
                        <?php foreach ($padroes as $p): ?>
                            <?php
                            $rotuloDia  = $diasSemana[(int) $p['dia_semana']] ?? '-';
                            $horaIni    = substr($p['hora_inicio'], 0, 5);
                            $horaFim    = substr($p['hora_fim'], 0, 5);
                            $textoBusca = mb_strtolower($p['nome'] . ' ' . $rotuloDia . ' ' . ($p['igreja'] ?? ''));
                            ?>
                            <div class="p-3 rounded-3 item-lista-mobile <?= $p['ativo'] ? '' : 'opacity-75' ?>"
                                 data-busca="<?= e($textoBusca) ?>">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                    <div class="fw-bold text-dark"><?= e($p['nome']) ?></div>
                                    <?php if ($p['ativo']): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill flex-shrink-0">Ativo</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill flex-shrink-0">Desativado</span>
                                    <?php endif; ?>
                                </div>

                                <div class="small text-secondary mb-2">
                                    <?= e($rotuloDia) ?> · <?= e($horaIni) ?> às <?= e($horaFim) ?>
                                </div>

                                <?php if ($ehGeral): ?>
                                    <div class="mb-2">
                                        <span class="badge bg-white text-dark border fw-normal">
                                            <?= e($p['igreja']) ?>
                                        </span>
                                    </div>
                                <?php endif; ?>

                                <div class="d-flex gap-2 pt-2 border-top border-light-subtle">
                                    <form method="POST" class="flex-fill">
                                        <?= csrfCampo() ?>
                                        <input type="hidden" name="acao" value="alternar_padrao">
                                        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-secondary rounded-3 w-100">
                                            <?= $p['ativo'] ? 'Desativar' : 'Ativar' ?>
                                        </button>
                                    </form>
                                    <form method="POST" class="flex-fill">
                                        <?= csrfCampo() ?>
                                        <input type="hidden" name="acao" value="remover_padrao">
                                        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger rounded-3 w-100"
                                                data-confirma="Remover este evento padrão? Os eventos já gerados continuam.">
                                            Remover
                                        </button>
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
    const campoBusca  = document.getElementById('busca-padroes');
    const itensMobile = document.querySelectorAll('#lista-padroes-mobile .item-lista-mobile');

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