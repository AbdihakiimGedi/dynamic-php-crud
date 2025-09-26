<?php
$host = "localhost";
$user = "root";
$pass = "";
$db   = "users";

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

$tables = [];
$res = $conn->query("SHOW TABLES");
while($row = $res->fetch_array()) $tables[] = $row[0];

$selected_table = "";
$columns_view = [];
$columns_add = [];
$table_data = [];

// Message flag
$action_message = '';

// Determine selected table
if (isset($_POST['table_name_add'])) $selected_table = $_POST['table_name_add'];
elseif (isset($_GET['table_name_add'])) $selected_table = $_GET['table_name_add'];

// Handle insert
if (isset($_POST['insert_data']) && !empty($_POST['insert_table'])) {
    $selected_table = $_POST['insert_table'];
    if(isset($_POST['data']) && is_array($_POST['data'])){
        $values = [];
        foreach ($_POST['data'] as $key => $value) $values[$key] = $conn->real_escape_string($value);
        if(!empty($values)) {
            $conn->query("INSERT INTO `$selected_table` (".implode(",", array_keys($values)).") VALUES ('".implode("','", array_values($values))."')");
            $action_message = 'Row Inserted!';
        }
    }
}

// Handle update
if(isset($_POST['update_data'])){
    $id = $_POST['id'];
    $selected_table = $_POST['edit_table'];
    if(isset($_POST['data']) && is_array($_POST['data'])){
        $updates = [];
        foreach($_POST['data'] as $key => $value){
            $updates[] = "`$key`='".$conn->real_escape_string($value)."'";
        }
        if(!empty($updates)){
            $conn->query("UPDATE `$selected_table` SET ".implode(",",$updates)." WHERE id=$id");
            $action_message = 'Row Updated!';
        }
    }
}

// Handle delete
if(isset($_POST['delete_id']) && !empty($_POST['delete_id'])){
    $id = $_POST['delete_id'];
    $selected_table = $_POST['delete_table'];
    $conn->query("DELETE FROM `$selected_table` WHERE id=$id");
    $action_message = 'Row Deleted!';
}

// Fetch columns and data
if(!empty($selected_table) && in_array($selected_table,$tables)){
    $res = $conn->query("SELECT * FROM `$selected_table`");
    if($res){
        $columns_view = [];
        $table_data = [];
        foreach($res->fetch_fields() as $f) $columns_view[] = $f->name;
        $res->data_seek(0);
        while($row = $res->fetch_assoc()) $table_data[] = $row;

        $columns_add = [];
        foreach($res->fetch_fields() as $f){
            if(strpos(strtolower($f->flags),'auto_increment')===false && strtolower($f->name)!='id')
                $columns_add[] = $f->name;
        }
        if(empty($columns_add) && count($columns_view)>1){
            $columns_add = $columns_view; array_shift($columns_add);
        }
    }
}

// Get descriptive column for foreign keys
function getDisplayColumn($conn, $table){
    $res = $conn->query("SHOW COLUMNS FROM `$table`");
    $descriptive = ['name','title','full_name','username','product_name'];
    while($col=$res->fetch_assoc()) if(in_array($col['Field'],$descriptive)) return $col['Field'];
    $res->data_seek(0); $first = $res->fetch_assoc();
    return $first['Field'];
}

// Fetch foreign key info
$foreign_keys=[];
if(!empty($selected_table)){
    $fk_res = $conn->query("SELECT COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME 
        FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
        WHERE TABLE_SCHEMA='{$db}' AND TABLE_NAME='{$selected_table}' AND REFERENCED_TABLE_NAME IS NOT NULL");
    while($fk=$fk_res->fetch_assoc()) $foreign_keys[$fk['COLUMN_NAME']] = ['ref_table'=>$fk['REFERENCED_TABLE_NAME'],'ref_column'=>$fk['REFERENCED_COLUMN_NAME']];
}

// Prepare foreign key options
$fk_options = [];
foreach($foreign_keys as $col=>$fk){
    $ref_table = $fk['ref_table'];
    $ref_col = $fk['ref_column'];
    $disp_col = getDisplayColumn($conn, $ref_table);
    $res_fk = $conn->query("SELECT `$ref_col`,`$disp_col` FROM `$ref_table`");
    $opts = [];
    while($o=$res_fk->fetch_assoc()){
        $opts[] = ['id'=>$o[$ref_col],'name'=>$o[$disp_col]];
    }
    $fk_options[$col] = $opts;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Dynamic Table CRUD</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/css/bootstrap.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<style>
.table th, .table td { text-align:center; vertical-align:middle; }
.table th { background:#0d6efd; color:#fff; }
</style>
</head>
<body>
<div class="container mt-5">
<h2 class="text-center mb-4">Dynamic Table CRUD</h2>

<form method="post" class="mb-3 d-flex justify-content-center">
<select name="table_name_add" class="form-select me-2" required style="max-width:300px;">
<option value="">-- Select Table --</option>
<?php foreach($tables as $t): ?>
<option value="<?= $t ?>" <?= $selected_table==$t?'selected':'' ?>><?= ucfirst($t) ?></option>
<?php endforeach; ?>
</select>
<button type="submit" class="btn btn-success">Fetch Table</button>
</form>

<?php if($action_message): ?>
<script>
Swal.fire('Success','<?= $action_message ?>','success');
</script>
<?php endif; ?>

<?php if(!empty($columns_add)): ?>
<div class="text-center mb-3"><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addModal">Add New Row</button></div>

<!-- Add Modal -->
<div class="modal fade" id="addModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title">Add Row</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body">
<form method="post">
<?php foreach($columns_add as $col): ?>
<div class="mb-3">
<label class="form-label"><?= ucfirst($col) ?></label>
<?php if(isset($fk_options[$col])): ?>
<select class="form-select" name="data[<?= $col ?>]" required>
<option value="">-- Select <?= ucfirst($col) ?> --</option>
<?php foreach($fk_options[$col] as $o): ?>
<option value="<?= $o['id'] ?>"><?= $o['name'] ?></option>
<?php endforeach; ?>
</select>
<?php else: ?>
<input type="text" class="form-control" name="data[<?= $col ?>]" required>
<?php endif; ?>
</div>
<?php endforeach; ?>
<input type="hidden" name="insert_table" value="<?= $selected_table ?>">
<button type="submit" name="insert_data" class="btn btn-success w-100">Insert</button>
</form>
</div></div></div></div>
<?php endif; ?>

<?php if(!empty($columns_view) && !empty($table_data)): ?>
<div class="table-responsive">
<table class="table table-bordered table-striped table-hover mt-3" id="dataTable">
<thead class="table-dark"><tr>
<?php foreach($columns_view as $col): ?><th><?= ucfirst($col) ?></th><?php endforeach; ?><th>Actions</th></tr></thead>
<tbody>
<?php foreach($table_data as $row): ?>
<tr>
<?php foreach($columns_view as $col): ?><td><?= $row[$col] ?></td><?php endforeach; ?>
<td>
<button class="btn btn-warning btn-sm edit-btn" data-row='<?= json_encode($row) ?>' data-bs-toggle="modal" data-bs-target="#editModal">Edit</button>
<form method="post" style="display:inline;" onsubmit="return confirm('Delete this row?');">
<input type="hidden" name="delete_id" value="<?= $row['id'] ?>">
<input type="hidden" name="delete_table" value="<?= $selected_table ?>">
<button type="submit" class="btn btn-danger btn-sm">Delete</button>
</form>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?php endif; ?>

<!-- Edit Modal -->
<div class="modal fade" id="editModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form method="post" id="editForm">
        <div class="modal-header">
          <h5 class="modal-title">Edit Row</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body" id="editInputs"></div>
        <input type="hidden" name="id" id="edit_id">
        <input type="hidden" name="edit_table" value="<?= $selected_table ?>">
        <button type="submit" name="update_data" class="btn btn-success w-100">Update</button>
      </form>
    </div>
  </div>
</div>

<script>
// Populate Edit Modal dynamically
const fkOptions = <?= json_encode($fk_options) ?>;
const foreignKeys = <?= json_encode(array_keys($fk_options)) ?>;

document.querySelectorAll('.edit-btn').forEach(btn => {
    btn.addEventListener('click', function(){
        const row = JSON.parse(this.dataset.row);
        const editInputs = document.getElementById('editInputs');
        editInputs.innerHTML = '';

        for(let key in row){
            if(key === 'id') continue;
            let input = `<input type="text" class="form-control" name="data[${key}]" value="${row[key]}" required>`;

            if(key === 'gender'){
                input = `<select class="form-select" name="data[gender]" required>
                            <option value="Male" ${row[key]=='Male'?'selected':''}>Male</option>
                            <option value="Female" ${row[key]=='Female'?'selected':''}>Female</option>
                            <option value="Other" ${row[key]=='Other'?'selected':''}>Other</option>
                         </select>`;
            } else if(foreignKeys.includes(key)){
                input = `<select class="form-select" name="data[${key}]" required>
                         <option value="">-- Select --</option>`;
                fkOptions[key].forEach(o=>{
                    input += `<option value="${o.id}" ${row[key]==o.id?'selected':''}>${o.name}</option>`;
                });
                input += `</select>`;
            }

            editInputs.innerHTML += `<div class="mb-2"><label>${key.charAt(0).toUpperCase()+key.slice(1)}</label>${input}</div>`;
        }
        document.getElementById('edit_id').value = row.id;
    });
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
