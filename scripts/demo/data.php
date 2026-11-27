<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tripbook contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * The demo library of scripts/seed-demo.php: famous European places within driving range of a
 * home in Munich. `commonsFile` is a freely licensed photo of the place on Wikimedia Commons.
 */

const DEMO_HOME = ['lat' => 48.1371, 'lon' => 11.5754, 'label' => 'Munich, Germany'];

const DEMO_COLLECTIONS = [
	'Castles and old towns' => 'Fortresses, palaces and the streets around them.',
	'Lakes and mountains' => 'Alpine lakes, peaks and waterfalls.',
	'Cities and monuments' => 'Landmarks that shape a skyline.',
];

const DEMO_PLACES = [
	[
		'name' => 'Neuschwanstein Castle',
		'description' => "Nineteenth-century palace on a rugged hill above the Alpine foothills.\n\n- Tours are guided and timed\n- Marienbrücke has the classic view",
		'latitude' => 47.5576, 'longitude' => 10.7498, 'locationText' => 'Schwangau, Germany',
		'category' => 'tour', 'status' => 'visited', 'rating' => 5, 'tags' => ['castle', 'alps'],
		'collection' => 'Castles and old towns', 'commonsFile' => 'Neuschwanstein Castle 2024-02.jpg',
	],
	[
		'name' => 'Hallstatt',
		'description' => "Lakeside village of wooden houses below the Dachstein mountains.\n\n- The lakeshore walk is short and flat\n- Arrive early: day visitors fill it by noon",
		'latitude' => 47.5622, 'longitude' => 13.6493, 'locationText' => 'Upper Austria, Austria',
		'category' => 'place', 'status' => 'visited', 'rating' => 5, 'tags' => ['village', 'lake'],
		'collection' => 'Lakes and mountains', 'commonsFile' => 'Hallstatt - Zentrum .JPG',
	],
	[
		'name' => 'Lake Bled',
		'description' => "Glacial lake with a church on its island and a castle on the cliff above.\n\n- A flat path circles the lake in about two hours\n- Traditional pletna boats row to the island",
		'latitude' => 46.3636, 'longitude' => 14.0938, 'locationText' => 'Bled, Slovenia',
		'category' => 'general', 'status' => 'visited', 'rating' => 4, 'tags' => ['lake', 'island'],
		'collection' => 'Lakes and mountains', 'commonsFile' => 'Aerial image of Lake Bled (view from the southwest).jpg',
	],
	[
		'name' => 'Plitvice Lakes',
		'description' => "Sixteen terraced lakes joined by waterfalls, linked by wooden boardwalks.\n\n- Flat boardwalk routes of one to four hours",
		'latitude' => 44.8654, 'longitude' => 15.5820, 'locationText' => 'Lika-Senj, Croatia',
		'category' => 'route', 'status' => 'planned', 'rating' => null, 'tags' => ['lake', 'waterfall', 'hiking'],
		'collection' => 'Lakes and mountains', 'commonsFile' => 'Plitvice Lakes National Park (2).jpg',
	],
	[
		'name' => 'Cinque Terre',
		'description' => "Five fishing villages on the cliffs of the Ligurian coast.\n\n- A train links the villages\n- The coastal path between them needs a park card",
		'latitude' => 44.1350, 'longitude' => 9.6848, 'locationText' => 'Liguria, Italy',
		'category' => 'route', 'status' => 'planned', 'rating' => null, 'tags' => ['coast', 'village', 'hiking'],
		'collection' => 'Castles and old towns', 'commonsFile' => 'Vernazza, Cinque Terre (panorama).jpg',
	],
	[
		'name' => 'Prague Castle',
		'description' => "One of the largest castle complexes in the world, above the Vltava.\n\n- The grounds are free; the buildings need a ticket\n- The changing of the guard is at noon",
		'latitude' => 50.0909, 'longitude' => 14.4005, 'locationText' => 'Prague, Czechia',
		'category' => 'place', 'status' => 'visited', 'rating' => 4, 'tags' => ['castle', 'city'],
		'collection' => 'Castles and old towns', 'commonsFile' => 'Castillo de Praga, Praga, República Checa, 2022-07-02, DD 209.jpg',
	],
	[
		'name' => 'Mont-Saint-Michel',
		'description' => "Abbey on a tidal island off the coast of Normandy.\n\n- Shuttles run from the car park on the mainland\n- Check the tide times before walking on the sand",
		'latitude' => 48.6361, 'longitude' => -1.5115, 'locationText' => 'Normandy, France',
		'category' => 'place', 'status' => 'planned', 'rating' => null, 'tags' => ['abbey', 'coast'],
		'collection' => 'Cities and monuments', 'commonsFile' => 'Mont St Michel 3, Brittany, France - July 2011.jpg',
	],
	[
		'name' => 'Eiffel Tower',
		'description' => "Wrought-iron lattice tower on the Champ de Mars, completed in 1889.\n\n- Go up at sunset for the views\n- The lights sparkle every hour after dark",
		'latitude' => 48.8584, 'longitude' => 2.2945, 'locationText' => 'Paris, France',
		'category' => 'place', 'status' => 'visited', 'rating' => 5, 'tags' => ['landmark', 'city'],
		'collection' => 'Cities and monuments', 'commonsFile' => 'Tour Eiffel Wikimedia Commons.jpg',
	],
	[
		'name' => 'Colosseum',
		'description' => "The largest amphitheatre of the Roman Empire, opened in 80 AD.\n\n- Book the underground tour in advance",
		'latitude' => 41.8902, 'longitude' => 12.4922, 'locationText' => 'Rome, Italy',
		'category' => 'place', 'status' => 'planned', 'rating' => null, 'tags' => ['landmark', 'history'],
		'collection' => 'Cities and monuments', 'commonsFile' => 'Colosseo 2020.jpg',
	],
	[
		'name' => 'Tre Cime di Lavaredo',
		'description' => "Three limestone peaks of the Dolomites, circled by a well-made trail.\n\n- The loop from Rifugio Auronzo takes about three hours\n- The toll road closes in winter",
		'latitude' => 46.6186, 'longitude' => 12.3056, 'locationText' => 'Dolomites, Italy',
		'category' => 'route', 'status' => 'planned', 'rating' => null, 'tags' => ['mountains', 'hiking'],
		'collection' => 'Lakes and mountains', 'commonsFile' => 'Lavaredo.jpg',
	],
	[
		'name' => 'Rhine Falls',
		'description' => "The largest plain waterfall in Europe, 150 metres wide.\n\n- Boats go to the rock in the middle of the falls",
		'latitude' => 47.6779, 'longitude' => 8.6152, 'locationText' => 'Neuhausen am Rheinfall, Switzerland',
		'category' => 'general', 'status' => 'visited', 'rating' => 4, 'tags' => ['waterfall', 'river'],
		'collection' => 'Lakes and mountains', 'commonsFile' => 'Chutes du Rhin - Octobre 2021.jpg',
	],
	[
		'name' => 'Salzburg Old Town',
		'description' => "Baroque old town below the Hohensalzburg fortress.\n\n- The funicular climbs to the fortress\n- Most of the old town is car-free",
		'latitude' => 47.7995, 'longitude' => 13.0434, 'locationText' => 'Salzburg, Austria',
		'category' => 'tour', 'status' => 'visited', 'rating' => 4, 'tags' => ['old town', 'music'],
		'collection' => 'Castles and old towns', 'commonsFile' => 'Salzburg Altstadt vom Mönchsberg.jpg',
	],
];
