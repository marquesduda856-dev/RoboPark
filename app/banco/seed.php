<?php
function seedDados(): array
{
    return [
        'laboratorios' => [
            'redes'       => ['Lab de Redes',          'Bloco B', 24, 'Redes'],
            'eletronica'  => ['Lab de Eletrônica',     'Bloco A', 20, 'Eletrônica'],
            'automacao'   => ['Lab de Automação',      'Bloco C', 16, 'Automação'],
            'informatica' => ['Lab de Informática 2',  'Bloco B', 30, 'TI'],
        ],

        'equipamentos' => [
            'OSC-02' => ['Osciloscópio',         'eletronica',  'disponivel'],
            'OSC-05' => ['Osciloscópio reserva', 'eletronica',  'disponivel'],
            'CLP-01' => ['CLP Siemens',          'automacao',   'disponivel'],
            'SW-03'  => ['Switch Cisco',         'redes',       'disponivel'],
            'KIT-07' => ['Kit Arduino',          'eletronica',  'disponivel'],
            'IMP-3D' => ['Impressora 3D',        'informatica', 'manutencao'],
        ],

        'turmas' => [
            ['Informática',                              'INF 1A',               'Manhã'],
            ['Informática',                              'INF 2A',               'Tarde'],
            ['Informática',                              'INF 3B',               'Manhã'],
            ['Eletrotécnica',                            'ELT 2A',               'Manhã'],
            ['Eletrotécnica',                            'ELT 3B',               'Tarde'],
            ['Desenvolvimento de Sistemas',              'TADS 1A',              'Manhã'],
            ['Análise e Desenvolvimento de Sistemas',    'ADS 2A',               'Manhã'],
            ['Análise e Desenvolvimento de Sistemas',    'ADS 3C',               'Noite'],
            ['Sistemas de Informação',                   'SI 4A',                'Tarde'],
            ['Redes de Computadores',                    'Redes 3B',             'Manhã'],
            ['Eletrônica',                               'Eletrônica 1A',        'Manhã'],
            ['Eletrônica',                               'Eletrônica 2C',        'Noite'],
            ['Mecatrônica',                              'Mecatrônica 2B',       'Tarde'],
            ['Mecatrônica',                              'Mecatrônica 3B',       'Tarde'],
            ['Automação',                                'Automação 3A',         'Manhã'],
            ['Projeto Integrador',                       'Projeto Integrador',   'Tarde'],
            ['Projeto Integrador',                       'Projeto Integrador B', 'Noite'],
        ],

        'usuarios' => [
            ['Bia Santos',       'bia.santos@labschedule.edu.br',      '$2y$12$2ha71PdrRYzcd/w.mU4AaO9D6L.M.ACqUGuVap/tmh/YEbh6qafAy', 'Aluno',     'DEMO-0001', 'ADS 3C', ''],
            ['André Nogueira',   'andre.nogueira@labschedule.edu.br',  '$2y$12$4CudvCyYaa1pybXP4GAjNear6QdDdhkJGYSe0r2NBaQPQWQc8Kuze', 'Professor', null,        null,     ''],
            ['Carla Mendes',     'carla.mendes@labschedule.edu.br',    '$2y$12$2r48w6H8C8JpH5Ol8JaS1OnuxO9erJsXMoqkPfai5He/PEjMQNpuu', 'Técnico',   null,        null,     ''],
            ['Vitor Guilherme',  'vitor.guilherme@edu.senai.br',       '$2y$12$.MmghBD94fiFaLjcIRCKfu8bcYueAbClFRo7nqH2WEcxdo0mpWg26', 'Técnico',   null,        null,     'img/tecnicos/Vitor.webp'],
            ['Brenda Almeida',   'brenda.almeida@edu.senai.br',        '$2y$12$FhB92/biEKv1gSF5vNBVtu8tnmGuNFcjkc95/aewm60rC0xXHx5ya', 'Técnico',   null,        null,     'img/tecnicos/Brenda.webp'],
            ['Eduarda Marques',  'eduarda.b.marques@edu.senai.br',     '$2y$12$//W/gn1lg2C1gNFn7HcewOdow5THggP/lnGb.ImjZwiw7qLXgCUz2', 'Técnico',   null,        null,     'img/tecnicos/Eduarda.png'],
            ['Guilherme Silva',  'guilherme.h.silva17@edu.senai.br',   '$2y$12$2c4XNsPjwtGKqItyR4HhCOb2ekFMsK4EWz0wh8NUuHlg2EZ5g7O1i', 'Técnico',   null,        null,     'img/tecnicos/Guilherme.webp'],
        ],

        'tokens' => [
            'Professor' => '$2y$12$2O9KqlpBI15RDKMG2N68AuTxw.3/IsY83GoCK7Js/1DVqXjjS8rdq',
            'Técnico'   => '$2y$12$vxUXhWwkD.UPaz8JHjgNDukxMV7UHcK/2WBYfuSP3F9pORPjA4cOO',
        ],

        'horarios_fixos' => [
            ['lab'=>'informatica', 'dia'=>0, 'periodo'=>'m', 'turma'=>'INF 1A',               'resp'=>'Prof. Bruno Dias',       'equip'=>[]],
            ['lab'=>'informatica', 'dia'=>0, 'periodo'=>'t', 'turma'=>'ELT 3B',               'resp'=>'Profa. Ana Souza',       'equip'=>[]],
            ['lab'=>'informatica', 'dia'=>1, 'periodo'=>'t', 'turma'=>'INF 2A',               'resp'=>'Profa. Ana Souza',       'equip'=>[]],
            ['lab'=>'informatica', 'dia'=>2, 'periodo'=>'m', 'turma'=>'ELT 2A',               'resp'=>'Profa. Ana Souza',       'equip'=>[]],
            ['lab'=>'informatica', 'dia'=>3, 'periodo'=>'m', 'turma'=>'TADS 1A',              'resp'=>'Profa. Renata Cardoso',  'equip'=>[]],
            ['lab'=>'informatica', 'dia'=>3, 'periodo'=>'t', 'turma'=>'Projeto Integrador',   'resp'=>'Profa. Renata Cardoso',  'equip'=>[]],
            ['lab'=>'informatica', 'dia'=>3, 'periodo'=>'n', 'turma'=>'Projeto Integrador B', 'resp'=>'Prof. Paulo Mendes',     'equip'=>['OSC-02']],
            ['lab'=>'informatica', 'dia'=>4, 'periodo'=>'m', 'turma'=>'INF 3B',               'resp'=>'Prof. Bruno Dias',       'equip'=>[]],
            ['lab'=>'informatica', 'dia'=>4, 'periodo'=>'t', 'turma'=>'INF 2A',               'resp'=>'Profa. Ana Souza',       'equip'=>[]],
            ['lab'=>'redes', 'dia'=>0, 'periodo'=>'m', 'turma'=>'ADS 2A',   'resp'=>'Prof. Marcos Tavares', 'equip'=>[]],
            ['lab'=>'redes', 'dia'=>0, 'periodo'=>'t', 'turma'=>'SI 4A',    'resp'=>'Prof. André Nunes',    'equip'=>['SW-03']],
            ['lab'=>'redes', 'dia'=>1, 'periodo'=>'m', 'turma'=>'Redes 3B', 'resp'=>'Prof. Lucas Pereira',  'equip'=>[]],
            ['lab'=>'redes', 'dia'=>2, 'periodo'=>'t', 'turma'=>'ADS 3C',   'resp'=>'Profa. Beatriz Lima',  'equip'=>[]],
            ['lab'=>'redes', 'dia'=>3, 'periodo'=>'m', 'turma'=>'ADS 2A',   'resp'=>'Prof. Marcos Tavares', 'equip'=>[]],
            ['lab'=>'redes', 'dia'=>3, 'periodo'=>'t', 'turma'=>'SI 4A',    'resp'=>'Prof. André Nunes',    'equip'=>['SW-03']],
            ['lab'=>'redes', 'dia'=>4, 'periodo'=>'m', 'turma'=>'Redes 3B', 'resp'=>'Prof. Lucas Pereira',  'equip'=>[]],
            ['lab'=>'eletronica', 'dia'=>0, 'periodo'=>'m', 'turma'=>'Eletrônica 1A',  'resp'=>'Prof. Rafael Alves', 'equip'=>['OSC-02']],
            ['lab'=>'eletronica', 'dia'=>1, 'periodo'=>'t', 'turma'=>'Mecatrônica 2B', 'resp'=>'Profa. Carla Dias',  'equip'=>['KIT-07']],
            ['lab'=>'eletronica', 'dia'=>3, 'periodo'=>'m', 'turma'=>'Eletrônica 1A',  'resp'=>'Prof. Rafael Alves', 'equip'=>['OSC-02']],
            ['lab'=>'eletronica', 'dia'=>3, 'periodo'=>'t', 'turma'=>'Mecatrônica 2B', 'resp'=>'Profa. Carla Dias',  'equip'=>['KIT-07'], 'checkin'=>false],
            ['lab'=>'eletronica', 'dia'=>3, 'periodo'=>'n', 'turma'=>'Eletrônica 2C',  'resp'=>'Prof. Rafael Alves', 'equip'=>['OSC-02']],
            ['lab'=>'eletronica', 'dia'=>4, 'periodo'=>'m', 'turma'=>'Eletrônica 1A',  'resp'=>'Prof. Rafael Alves', 'equip'=>['OSC-02']],
            ['lab'=>'automacao', 'dia'=>0, 'periodo'=>'m', 'turma'=>'Automação 3A',   'resp'=>'Prof. Henrique Souza', 'equip'=>['CLP-01']],
            ['lab'=>'automacao', 'dia'=>2, 'periodo'=>'t', 'turma'=>'Mecatrônica 3B', 'resp'=>'Prof. Henrique Souza', 'equip'=>['CLP-01']],
            ['lab'=>'automacao', 'dia'=>3, 'periodo'=>'m', 'turma'=>'Automação 3A',   'resp'=>'Prof. Henrique Souza', 'equip'=>['CLP-01']],
            ['lab'=>'automacao', 'dia'=>3, 'periodo'=>'t', 'turma'=>'Mecatrônica 3B', 'resp'=>'Prof. Henrique Souza', 'equip'=>['CLP-01']],
        ],
    ];
}
