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

/** Folder in the user's Files where demo trip photos are uploaded. */
const DEMO_TRIPS_FOLDER = 'Tripbook Demo';

/*
 * Demo trips (created in order; GET /trips lists latest created first):
 * - Two documented road trips with Wikimedia Commons photos, multi-day stops and Markdown notes
 *   (one shared via a public read-only link).
 * - One upcoming planned trip without photos, drawn with a dashed line on the overview map.
 */
const DEMO_TRIPS = [
	[
		'name' => 'Swiss Waterfalls & Peaks',
		'folder' => 'Swiss Waterfalls & Peaks',
		'notes' => "Two-day drive from northern Switzerland into the Bernese Oberland.\n\n- Park by the **Lauterbrunnen** station and walk up the valley floor",
		'dayNotes' => [
			'2026-09-18' => 'Started early at the Rhine Falls before heading south to Lake Lucerne.',
			'2026-09-19' => 'Clear Alpine morning in **Lauterbrunnen** — seventy-two waterfalls around the valley.',
		],
		'share' => false,
		'stops' => [
			[
				'name' => 'Rhine Falls',
				'place' => 'Rhine Falls',
				'latitude' => 47.6779, 'longitude' => 8.6152,
				'note' => 'Took the yellow boat out to the central rock in the spray.',
				'photos' => [
					['file' => '01-rhine-falls.jpg', 'commonsFile' => 'Chutes du Rhin - Octobre 2021.jpg', 'takenAt' => '2026:09:18 09:30:00'],
				],
			],
			[
				'name' => 'Lucerne',
				'latitude' => 47.0516, 'longitude' => 8.3075,
				'note' => 'Crossed **Chapel Bridge** at golden hour before dinner along the Reuss.',
				'photos' => [
					['file' => '02-lucerne-bridge.jpg', 'commonsFile' => 'Luzern asv2022-10 Kapellbrücke img1.jpg', 'takenAt' => '2026:09:18 16:40:00'],
					['file' => '03-lucerne-oldtown.jpg', 'commonsFile' => 'Luzern Kapellbruecke.jpg', 'takenAt' => '2026:09:18 17:15:00'],
				],
			],
			[
				'name' => 'Lauterbrunnen',
				'latitude' => 46.5935, 'longitude' => 7.9091,
				'note' => 'Walked beneath **Staubbach Falls** with fresh snow on the high peaks.',
				'photos' => [
					['file' => '04-lauterbrunnen.jpg', 'commonsFile' => '043 Lauterbrunnen Photo by Giles Laurent.jpg', 'takenAt' => '2026:09:19 10:20:00'],
				],
			],
		],
	],
	[
		'name' => 'Dolomites & Ligurian Coast',
		'startDate' => '2027-06-14',
		'endDate' => '2027-06-17',
		'notes' => "Planned early-summer road trip across northern Italy from the Dolomites to the sea.\n\n- Reserve the **Rifugio Auronzo** toll pass ahead of time\n- Leave the car in La Spezia and take the regional train into Cinque Terre",
		'dayNotes' => [
			'2027-06-14' => 'Drive over the Brenner Pass to reach the **Dolomites** by midday.',
			'2027-06-16' => 'Head down to the Ligurian coast for the cliffside walk between villages.',
		],
		'share' => false,
		'stops' => [
			[
				'name' => 'Tre Cime di Lavaredo',
				'date' => '2027-06-14',
				'latitude' => 46.6186, 'longitude' => 12.3056,
				'note' => 'Three-hour loop trail from Rifugio Auronzo around the three limestone peaks.',
			],
			[
				'name' => 'Verona',
				'date' => '2027-06-15',
				'latitude' => 45.4384, 'longitude' => 10.9916,
				'note' => 'Evening walk across **Ponte Pietra** and dinner near Piazza delle Erbe.',
			],
			[
				'name' => 'Cinque Terre',
				'date' => '2027-06-16',
				'latitude' => 44.1350, 'longitude' => 9.6848,
				'note' => 'Coastal trail from Monterosso to **Vernazza**, then sunset by the harbour.',
			],
		],
	],
	[
		'name' => 'Alpine Lakes & Castles',
		'folder' => 'Alpine Lakes & Castles',
		'notes' => "Four-day road trip from Munich through Bavaria, the Salzkammergut and Slovenia.\n\n- Book **Neuschwanstein** timed tickets online a week ahead\n- Arrive in Hallstatt before 10:00 while the lakeshore is still quiet",
		'dayNotes' => [
			'2026-07-10' => 'Left Munich at 08:00 via the A95. Clear morning views over **Marienbrücke** and Lake Alpsee.',
			'2026-07-11' => 'Crossed into Austria to explore baroque **Salzburg** from the fortress down to Mirabell Gardens.',
			'2026-07-12' => 'Followed the lakes of the Salzkammergut south to **Hallstatt**.',
			'2026-07-13' => 'Crossed the Karawanks into Slovenia — rowed a *pletna* boat to Bled Island in the late afternoon.',
		],
		'share' => true,
		'stops' => [
			[
				'name' => 'Neuschwanstein Castle',
				'place' => 'Neuschwanstein Castle',
				'latitude' => 47.5576, 'longitude' => 10.7498,
				'note' => 'Walked up to **Marienbrücke** for the classic view over the gorge before the 11:00 guided tour, then down to Alpsee.',
				'photos' => [
					['file' => '01-neuschwanstein.jpg', 'commonsFile' => 'Neuschwanstein Castle 2024-02.jpg', 'takenAt' => '2026:07:10 09:30:00'],
					['file' => '02-marienbruecke.jpg', 'commonsFile' => 'Neuschwanstein Castle from Marienbrücke, 2011 May.jpg', 'takenAt' => '2026:07:10 09:45:00'],
					['file' => '03-schloss-front.jpg', 'commonsFile' => 'Schloss Neuschwanstein 2013.jpg', 'takenAt' => '2026:07:10 10:00:00'],
					['file' => '04-bavarian-valley.jpg', 'commonsFile' => 'Neuschwanstein Castle Overlooking the Bavarian Landscape - Flickr - Wloski.jpg', 'takenAt' => '2026:07:10 10:15:00'],
					['file' => '05-lake-view.jpg', 'commonsFile' => 'The lake view from Neuschwanstein.jpg', 'takenAt' => '2026:07:10 10:30:00'],
					['file' => '06-alpsee.jpg', 'commonsFile' => 'Alpsee Neuschwanstein.jpg', 'takenAt' => '2026:07:10 10:45:00'],
					['file' => '07-hohenschwangau.jpg', 'commonsFile' => 'Hohenschwangau Castle at Alpsee in Schwangau, Germany, 20250501 1717 8475.jpg', 'takenAt' => '2026:07:10 11:00:00'],
					['file' => '08-alpsee-castle.jpg', 'commonsFile' => 'Alpsee y Hohenschwangau, Schwangau, Alemania, 2015-02-15, DD 19.JPG', 'takenAt' => '2026:07:10 11:15:00'],
					['file' => '09-poellat-gorge.jpg', 'commonsFile' => 'Marienbrücke und Pöllatschlucht - panoramio.jpg', 'takenAt' => '2026:07:10 11:30:00'],
					['file' => '10-alpenrose-view.jpg', 'commonsFile' => 'Alpsee - Hohenschwangau Castle - Alpenrose - Neuschwanstein Castle 02.jpg', 'takenAt' => '2026:07:10 11:45:00'],
				],
			],
			[
				'name' => 'Salzburg Old Town',
				'place' => 'Salzburg Old Town',
				'latitude' => 47.7995, 'longitude' => 13.0434,
				'note' => 'Took the funicular up to **Hohensalzburg Fortress**, strolled along the Salzach and ended in Mirabell Gardens.',
				'photos' => [
					['file' => '11-salzburg-oldtown.jpg', 'commonsFile' => 'Salzburg Altstadt vom Mönchsberg.jpg', 'takenAt' => '2026:07:11 09:40:00'],
					['file' => '12-hohensalzburg.jpg', 'commonsFile' => 'Festung Hohensalzburg von Nordost.jpg', 'takenAt' => '2026:07:11 09:55:00'],
					['file' => '13-salzach-river.jpg', 'commonsFile' => 'Old Town Salzburg across the Salzach river.jpg', 'takenAt' => '2026:07:11 10:10:00'],
					['file' => '14-mirabell-gardens.jpg', 'commonsFile' => 'Salzburg Mirabellgarten-8098.jpg', 'takenAt' => '2026:07:11 10:25:00'],
					['file' => '15-giselakai.jpg', 'commonsFile' => 'Salzach seen from Giselakai Salzburg 2023-09-27 01.jpg', 'takenAt' => '2026:07:11 10:40:00'],
					['file' => '16-altstadt-gold.jpg', 'commonsFile' => 'Salzburg Altstadt Panorama 20240728 Gold P.jpg', 'takenAt' => '2026:07:11 10:55:00'],
					['file' => '17-fortress-west.jpg', 'commonsFile' => 'Salzburg Festung Westseite 01.jpg', 'takenAt' => '2026:07:11 11:10:00'],
					['file' => '18-fortress-hill.jpg', 'commonsFile' => 'Festung Hohensalzburg seen from the West, Salzburg, Austria, 20260430 1638 0140.jpg', 'takenAt' => '2026:07:11 11:25:00'],
					['file' => '19-salzach-embankment.jpg', 'commonsFile' => 'Salzburg Giselakai Salzach 922.jpg', 'takenAt' => '2026:07:11 11:40:00'],
					['file' => '20-salzach-evening.jpg', 'commonsFile' => '2018 - May - Salzach River at night in Salzburg.jpg', 'takenAt' => '2026:07:11 11:55:00'],
				],
			],
			[
				'name' => 'Hallstatt',
				'place' => 'Hallstatt',
				'latitude' => 47.5622, 'longitude' => 13.6493,
				'note' => 'Quiet lakeshore walk along the wooden houses before the midday boats arrived.',
				'photos' => [
					['file' => '21-hallstatt-centre.jpg', 'commonsFile' => 'Hallstatt - Zentrum .JPG', 'takenAt' => '2026:07:12 09:20:00'],
					['file' => '22-hallstatt-north.jpg', 'commonsFile' => 'Hallstatt - Nordansicht.JPG', 'takenAt' => '2026:07:12 10:45:00'],
				],
			],
			[
				'name' => 'Lake Bled',
				'place' => 'Lake Bled',
				'latitude' => 46.3636, 'longitude' => 14.0938,
				'note' => 'Two-hour flat loop around the lake and **Bled cream cake** overlooking the island.',
				'photos' => [
					['file' => '23-lake-bled-aerial.jpg', 'commonsFile' => 'Aerial image of Lake Bled (view from the southwest).jpg', 'takenAt' => '2026:07:13 14:30:00'],
					['file' => '24-bled-island.jpg', 'commonsFile' => 'Blejski otok, Bled, Slovenija (2025).jpg', 'takenAt' => '2026:07:13 16:15:00'],
				],
			],
		],
	],
];
