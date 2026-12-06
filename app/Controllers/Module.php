<?php

namespace App\Controllers;

class Module extends BaseController
{
    private array $modules = [
        'organisations' => ['organizations', 'Organisations', 'name'],
        'utilisateurs' => ['users', 'Utilisateurs', 'name'],
        'roles' => ['roles', 'Rôles et permissions', 'label'],
        'employes' => ['employees', 'Employés', 'last_name'],
        'contrats' => ['contracts', 'Contrats de travail', 'reference'],
        'avenants' => ['contract_amendments', 'Avenants', 'id'],
        'conges' => ['leave_requests', 'Congés et absences', 'id'],
        'presences' => ['attendance_records', 'Présences', 'work_date'],
        'bibliotheque-juridique' => ['legal_sources', 'Bibliothèque juridique', 'title'],
        'articles-juridiques' => ['legal_articles', 'Articles juridiques', 'article_number'],
        'documents' => ['documents', 'Coffre-fort documentaire', 'title'],
        'dossiers' => ['legal_cases', 'Dossiers juridiques', 'title'],
        'evenements' => ['professional_events', 'Chronologie professionnelle', 'title'],
        'simulations' => ['calculation_results', 'Simulateurs et résultats', 'calculation_type'],
        'fins-contrat' => ['contract_terminations', 'Embauche et fin de contrat', 'id'],
        'conformite' => ['notice_periods', 'Règles et conformité', 'applies_to'],
        'apprentissage' => ['quiz_results', 'Apprentissage', 'quiz_code'],
        'notifications' => ['notifications', 'Notifications', 'title'],
        'parametres-conges' => ['leave_policies', 'Politiques de congés', 'id'],
        'classifications' => ['employee_classifications', 'Classifications professionnelles', 'id'],
    ];

    public function index(string $slug)
    {
        $config = $this->config($slug);
        if (! $config) return $this->redirectModule($slug);
        [$table, $label, $titleField] = $config;
        $rows = db_connect()->table($table)->orderBy('id', 'DESC')->limit(200)->get()->getResultArray();
        return view('modules/index', ['slug'=>$slug, 'table'=>$table, 'label'=>$label, 'titleField'=>$titleField, 'rows'=>$rows]);
    }

    public function create(string $slug)
    {
        $config = $this->config($slug);
        if (! $config) return $this->redirectModule($slug);
        [$table, $label] = $config;
        return view('modules/form', ['slug'=>$slug, 'table'=>$table, 'label'=>$label, 'row'=>[], 'fields'=>$this->fields($table), 'action'=>site_url('modules/'.$slug)]);
    }

    public function store(string $slug)
    {
        return $this->save($slug, null);
    }

    public function edit(string $slug, int $id)
    {
        $config = $this->config($slug);
        if (! $config) return $this->redirectModule($slug);
        [$table, $label] = $config;
        $row = db_connect()->table($table)->where('id', $id)->get()->getRowArray();
        if (! $row) return redirect()->back()->with('error', 'Enregistrement introuvable.');
        return view('modules/form', ['slug'=>$slug, 'table'=>$table, 'label'=>$label, 'row'=>$row, 'fields'=>$this->fields($table), 'action'=>site_url('modules/'.$slug.'/'.$id)]);
    }

    public function update(string $slug, int $id)
    {
        return $this->save($slug, $id);
    }

    public function delete(string $slug, int $id)
    {
        $config = $this->config($slug);
        if (! $config) return $this->redirectModule($slug);
        db_connect()->table($config[0])->where('id', $id)->delete();
        return redirect()->to('/modules/'.$slug)->with('success', 'Enregistrement supprimé si aucune relation ne le bloque.');
    }

    private function save(string $slug, ?int $id)
    {
        $config = $this->config($slug);
        if (! $config) return $this->redirectModule($slug);
        $table = $config[0];
        $allowed = array_column($this->fields($table), 'name');
        $input = $this->request->getPost();
        $data = [];
        foreach ($allowed as $field) {
            if (array_key_exists($field, $input)) {
                $value = $input[$field];
                $data[$field] = is_string($value) && trim($value) === '' ? null : $value;
            }
        }
        if ($id) db_connect()->table($table)->where('id', $id)->update($data);
        else db_connect()->table($table)->insert($data);
        return redirect()->to('/modules/'.$slug)->with('success', 'Enregistrement sauvegardé.');
    }

    private function config(string $slug): ?array
    {
        return null;
    }

    private function redirectModule(string $slug)
    {
        $destinations = [
            'organisations' => '/organisations',
            'utilisateurs' => '/utilisateurs',
            'roles' => '/utilisateurs',
            'employes' => '/employes',
            'contrats' => '/contrats',
            'avenants' => '/contrats',
            'conges' => '/conges',
            'presences' => '/conges',
            'bibliotheque-juridique' => '/bibliotheque-juridique',
            'articles-juridiques' => '/bibliotheque-juridique',
            'documents' => '/coffre-fort',
            'dossiers' => '/litiges',
            'evenements' => '/evenements',
            'simulations' => '/simulations',
            'fins-contrat' => '/fins-contrat',
            'conformite' => '/conformite',
            'apprentissage' => '/apprentissage',
            'notifications' => '/notifications',
            'parametres-conges' => '/conges/parametres',
            'classifications' => '/employes',
        ];
        return isset($destinations[$slug])
            ? redirect()->to($destinations[$slug])
            : redirect()->to('/tableau-de-bord')->with('error', 'Module inconnu.');
    }

    private function fields(string $table): array
    {
        $fields = db_connect()->getFieldData($table);
        $result = [];
        foreach ($fields as $field) {
            $name = $field->name;
            if (in_array($name, ['id','created_at','updated_at','password_hash','sha256','file_path'], true)) continue;
            $result[] = ['name'=>$name, 'type'=>strtolower($field->type), 'nullable'=>(bool)($field->nullable ?? true)];
        }
        return $result;
    }
}
