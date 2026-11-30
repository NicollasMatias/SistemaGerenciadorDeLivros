<?php

function escapar($valor)
{
    return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function obterTextoPost($campo)
{
    return isset($_POST[$campo]) && is_string($_POST[$campo]) ? trim($_POST[$campo]) : '';
}

function validarInteiroNaoNegativo($valor, $campo)
{
    $validado = filter_var($valor, FILTER_VALIDATE_INT);
    if ($validado === false || $validado < 0) {
        throw new InvalidArgumentException('Informe um número inteiro igual ou maior que zero para ' . $campo . '.');
    }

    return $validado;
}

function redirecionarComMensagem($mensagem, $tipo)
{
    header('Location: manipular_banco.php?tipo=' . rawurlencode($tipo) . '&mensagem=' . rawurlencode($mensagem));
    exit;
}

$mensagem = isset($_GET['mensagem']) && is_string($_GET['mensagem']) ? $_GET['mensagem'] : '';
$tipoMensagem = isset($_GET['tipo']) && $_GET['tipo'] === 'sucesso' ? 'sucesso' : 'erro';
$livros = [];

try {
    require_once __DIR__ . DIRECTORY_SEPARATOR . 'conexao.php';
} catch (PDOException $erro) {
    error_log($erro->getMessage());
    $mensagem = 'Não foi possível conectar ao banco de dados. Verifique a configuração do PDO e do MySQL.';
    $tipoMensagem = 'erro';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($pdo)) {
    try {
        $acao = obterTextoPost('acao');

        if ($acao === 'insert') {
            $titulo = obterTextoPost('title');
            $editora = obterTextoPost('editora');
            $autor = obterTextoPost('autor');

            if ($titulo === '' || $editora === '' || $autor === '') {
                throw new InvalidArgumentException('Título, editora e autor são obrigatórios.');
            }

            $numPaginas = validarInteiroNaoNegativo(obterTextoPost('num_pag'), 'número de páginas');
            $quantidade = validarInteiroNaoNegativo(obterTextoPost('qtd_dsp'), 'quantidade disponível');
            $anoInformado = obterTextoPost('ano_pub');
            $ano = $anoInformado === '' ? null : validarInteiroNaoNegativo($anoInformado, 'ano de publicação');
            $generoInformado = obterTextoPost('gender');
            $genero = $generoInformado === '' ? null : $generoInformado;

            $sql = 'INSERT INTO cadastros (title, editora, num_pag, qtd_dsp, autor, ano_pub, gender)
                    VALUES (:title, :editora, :num_pag, :qtd_dsp, :autor, :ano_pub, :gender)';
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':title' => $titulo,
                ':editora' => $editora,
                ':num_pag' => $numPaginas,
                ':qtd_dsp' => $quantidade,
                ':autor' => $autor,
                ':ano_pub' => $ano,
                ':gender' => $genero,
            ]);

            redirecionarComMensagem('Livro cadastrado com sucesso.', 'sucesso');
        }

        if ($acao === 'update') {
            $id = filter_var(obterTextoPost('id'), FILTER_VALIDATE_INT);
            $campo = obterTextoPost('campo');
            $camposPermitidos = ['title', 'editora', 'num_pag', 'qtd_dsp', 'autor', 'ano_pub', 'gender'];
            $valor = obterTextoPost('novo_valor');

            if ($id === false || $id < 1) {
                throw new InvalidArgumentException('Informe um ID de livro válido.');
            }
            if (!in_array($campo, $camposPermitidos, true)) {
                throw new InvalidArgumentException('Selecione um campo válido para atualizar.');
            }
            if ($valor === '') {
                throw new InvalidArgumentException('Informe o novo valor do campo.');
            }
            if (in_array($campo, ['num_pag', 'qtd_dsp', 'ano_pub'], true)) {
                $valor = validarInteiroNaoNegativo($valor, 'novo valor');
            }

            $stmt = $pdo->prepare('UPDATE cadastros SET `' . $campo . '` = :valor WHERE id = :id');
            $stmt->execute([':valor' => $valor, ':id' => $id]);

            if ($stmt->rowCount() === 0) {
                $verificar = $pdo->prepare('SELECT id FROM cadastros WHERE id = :id');
                $verificar->execute([':id' => $id]);
                if (!$verificar->fetch()) {
                    throw new RuntimeException('Nenhum livro foi encontrado com esse ID.');
                }
            }

            redirecionarComMensagem('Livro atualizado com sucesso.', 'sucesso');
        }

        if ($acao === 'delete') {
            $id = filter_var(obterTextoPost('id'), FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) {
                throw new InvalidArgumentException('Informe um ID de livro válido para excluir.');
            }

            $stmt = $pdo->prepare('DELETE FROM cadastros WHERE id = :id');
            $stmt->execute([':id' => $id]);
            if ($stmt->rowCount() === 0) {
                throw new RuntimeException('Nenhum livro foi encontrado com esse ID.');
            }

            redirecionarComMensagem('Livro excluído com sucesso.', 'sucesso');
        }

        throw new InvalidArgumentException('Ação não reconhecida.');
    } catch (InvalidArgumentException $erro) {
        redirecionarComMensagem($erro->getMessage(), 'erro');
    } catch (PDOException $erro) {
        error_log($erro->getMessage());
        redirecionarComMensagem('Não foi possível concluir a operação no banco de dados. Verifique a tabela livros.', 'erro');
    } catch (RuntimeException $erro) {
        redirecionarComMensagem($erro->getMessage(), 'erro');
    }
}

if (isset($pdo)) {
    try {
        $stmt = $pdo->query('SELECT id, title, editora, num_pag, qtd_dsp, autor, ano_pub, gender FROM cadastros ORDER BY id');
        $livros = $stmt->fetchAll();
    } catch (PDOException $erro) {
        error_log($erro->getMessage());
        $mensagem = 'Não foi possível carregar os livros. Verifique se a tabela cadastros tem os campos esperados.';
        $tipoMensagem = 'erro';
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Bookolection</title>
    <link rel="stylesheet" href="styles2.css">
</head>
<body>
    <div class="hero">
        <h1>Bookolection</h1>
        <p id="mensagem" role="status"<?= $mensagem !== '' ? ' class="' . escapar($tipoMensagem) . '"' : ' hidden' ?>><?= escapar($mensagem) ?></p>

        <div class="manipulacoes">
            <div class="card">
                <h2>Cadastrar Livro</h2>
                <form method="post" action="manipular_banco.php" class="form-card">
                    <input type="hidden" name="acao" value="insert">
                    <label>Título <input name="title" placeholder="Obrigatório" required></label><br>
                    <label>Editora <input name="editora" placeholder="Obrigatório" required></label><br>
                    <label>Número de páginas <input name="num_pag" placeholder="Obrigatório" type="number" min="0" required></label><br>
                    <label>Quantidade disponível <input name="qtd_dsp" placeholder="Obrigatório" type="number" min="0" required></label><br>
                    <label>Autor <input name="autor" placeholder="Obrigatório" required></label><br>
                    <label>Ano de publicação <input name="ano_pub" placeholder="Opcional" type="number" min="0"></label><br>
                    <label>Gênero <input name="gender" placeholder="Opcional"></label><br>
                    <div class="form-button">
                        <button type="submit">Cadastrar</button>
                    </div>
                </form>
            </div>
            <div class="card">
                <h2>Atualizar um campo do livro</h2>
                <form method="post" action="manipular_banco.php" class="form-card">
                    <input type="hidden" name="acao" value="update">
                    <label>ID do livro</label>
                    <input name="id" type="number" min="1" required>
                    <label>Campo que deseja modificar:
                        <select name="campo" required>
                            <option value="">Selecione um campo</option>
                            <option value="title">Título</option>
                            <option value="editora">Editora</option>
                            <option value="num_pag">Número de páginas</option>
                            <option value="qtd_dsp">Quantidade disponível</option>
                            <option value="autor">Autor</option>
                            <option value="ano_pub">Ano de publicação</option>
                            <option value="gender">Gênero</option>
                        </select>
                    </label>
                    <label>Novo valor</label>
                    <input name="novo_valor" type="text" required>
                    <div class="form-button">
                        <button type="submit">Atualizar campo</button>
                    </div>
                </form>
            </div>
            <div class="library">
                <h2>Biblioteca: </h2>
                <table border="1" cellpadding="6" class="books-on-the-shelf">
                    <thead><tr><th>ID</th><th>Título</th><th>Editora</th><th>Páginas</th><th>Qtd.</th><th>Autor</th><th>Ano</th><th>Gênero</th><th>DELETE</th></tr></thead>
                    <tbody>
                    <?php foreach ($livros as $livro): ?>
                        <tr>
                            <td><?= escapar($livro['id']) ?></td>
                            <td><?= escapar($livro['title']) ?></td>
                            <td><?= escapar($livro['editora']) ?></td>
                            <td><?= escapar($livro['num_pag']) ?></td>
                            <td><?= escapar($livro['qtd_dsp']) ?></td>
                            <td><?= escapar($livro['autor']) ?></td>
                            <td><?= escapar($livro['ano_pub']) ?></td>
                            <td><?= escapar($livro['gender']) ?></td>
                            <td>
                                <form method="post" action="manipular_banco.php">
                                    <input type="hidden" name="acao" value="delete">
                                    <input type="hidden" name="id" value="<?= escapar($livro['id']) ?>">
                                    <button type="submit" class="delete-button">Excluir</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <template id="linha-livro">
        <tr>
            <td></td><td></td><td></td><td></td>
            <td></td><td></td><td></td><td></td>
            <td>
                <form method="post" action="manipular_banco.php">
                    <input type="hidden" name="acao" value="delete">
                    <input type="hidden" name="id">
                    <button type="submit" class="delete-button">Excluir</button>
                </form>
            </td>
        </tr>
    </template>
</body>
</html>
