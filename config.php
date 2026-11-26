<?php
/**
 * Configuración global del Agente de Marcajes UNAG
 */

return [
    'base_dir' => 'G:\\Mi unidad\\Documentos\\marcajes_reloj',
    
    // Catálogo de Sedes y Relojes conocidos
    'sedes' => [
        'SEDE CATACAMAS' => [
            'code' => 'CATACAMAS',
            'label' => 'Sede Catacamas (Central)',
            'multi_clock' => true,
            'clocks' => [
                'CB' => [
                    'code' => 'CB',
                    'name' => 'Caballerizas',
                    'keywords' => ['CB', 'CABALLERIZA', 'CABALLERIZAS', 'RELOJ 4', 'RELOJ_4', 'RELOJ_04', 'CATACAMAS 4']
                ],
                'CL' => [
                    'code' => 'CL',
                    'name' => 'Clínica Médica / Vida Estudiantil',
                    'keywords' => ['CL', 'CLINICA', 'VIDA_ESTUDIANTIL', 'VIDA ESTUDIANTIL', 'RELOJ 2', 'RELOJ_2', 'RELOJ_02', 'CATACAMAS 2']
                ],
                'CV' => [
                    'code' => 'CV',
                    'name' => 'Clínica / Hospital Veterinario',
                    'keywords' => ['CV', 'HV', 'VETERINARIO', 'HOSPITAL', 'RELOJ 3', 'RELOJ_3', 'RELOJ_03', 'CATACAMAS 3']
                ],
                'QP' => [
                    'code' => 'QP',
                    'name' => 'Quiebra Patas (Principal)',
                    'keywords' => ['QP', 'QUIEBRA_PATAS', 'QUIEBRA PATAS', 'RELOJ 1', 'RELOJ_1', 'RELOJ_01', 'CATACAMAS_001']
                ],
            ]
        ],
        'SEDE  COMAYAGUA' => [
            'code' => 'COMAYAGUA',
            'label' => 'Sede Comayagua',
            'multi_clock' => false,
            'clocks' => [
                'COMAYAGUA' => [
                    'code' => 'COMAYAGUA',
                    'name' => 'Reloj Único Comayagua',
                    'keywords' => ['COMAYAGUA']
                ]
            ]
        ],
        'SEDE TOMALA' => [
            'code' => 'TOMALA',
            'label' => 'Sede Tomalá',
            'multi_clock' => false,
            'clocks' => [
                'TOMALA' => [
                    'code' => 'TOMALA',
                    'name' => 'Reloj Único Tomalá',
                    'keywords' => ['TOMALA']
                ]
            ]
        ],
        'MISTRUK' => [
            'code' => 'MISTRUK',
            'label' => 'Mistruk',
            'multi_clock' => false,
            'clocks' => [
                'MISTRUK' => [
                    'code' => 'MISTRUK',
                    'name' => 'Reloj Único Mistruk',
                    'keywords' => ['MISTRUK']
                ]
            ]
        ]
    ],

    // Mapa de nombres de meses para ordenamiento cronológico y nombres de archivo
    'months' => [
        1  => 'ENERO',
        2  => 'FEBRERO',
        3  => 'MARZO',
        4  => 'ABRIL',
        5  => 'MAYO',
        6  => 'JUNIO',
        7  => 'JULIO',
        8  => 'AGOSTO',
        9  => 'SEPTIEMBRE',
        10 => 'OCTUBRE',
        11 => 'NOVIEMBRE',
        12 => 'DICIEMBRE'
    ]
];
