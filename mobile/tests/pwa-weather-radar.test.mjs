import test from 'node:test';
import assert from 'node:assert/strict';
import { radarCoordinates, radarFrames, radarTile, mapTiles, radarWidthKm, timelineState } from '../src/weather-radar.mjs';

test('radar coordinates are explicit, bounded and rounded for privacy', () => {
    assert.deepEqual(radarCoordinates(44.39125, 7.54701), {lat:44.39,lon:7.55});
    assert.equal(radarCoordinates('', '7'), null);
    assert.equal(radarCoordinates(null, 0), null);
    assert.equal(radarCoordinates(89, 0), null);
    assert.equal(radarCoordinates(0, 181), null);
    assert.deepEqual(radarCoordinates(0,0), {lat:0,lon:0});
});

test('catalog frames are sorted, deduplicated and distinguish nowcast', () => {
    const now = 1800000000;
    const frames = radarFrames({radar:{past:[{time:now-600},{time:now-1200},{time:now-99999},{time:'bad'}],nowcast:[{time:now+600},{time:now-600},{time:now+99999}]}},now);
    assert.deepEqual(frames,[{time:now-1200,kind:'past'},{time:now-600,kind:'past'},{time:now+600,kind:'nowcast'}]);
    assert.deepEqual(radarFrames(null,now),[]);
});

test('point tiles use documented decimal coordinates and fixed trusted host', () => {
    assert.equal(radarTile({time:1800000000},{lat:0,lon:7},8),'https://api.librewxr.net/v2/radar/1800000000/256/8/0.00/7.00/10/1_1.png');
});

test('base map wraps antimeridian and has correct equatorial scale', () => {
    const tiles = mapTiles({lat:0,lon:180},8);
    assert.equal(tiles.length,4);
    assert.ok(tiles.some(tile=>tile.x===0));
    assert.ok(tiles.some(tile=>tile.x===255));
    assert.ok(tiles.every(tile=>tile.y>=0&&tile.y<256));
    assert.ok(Math.abs(radarWidthKm({lat:0,lon:0},8)-156.54)<0.1);
});

test('timeline controls and history/forecast split reflect available frames', () => {
    const frames = [{kind:'past',time:1},{kind:'past',time:2},{kind:'nowcast',time:3}];
    assert.deepEqual(timelineState([],0),{progress:0,split:100,latest:-1,previous:false,next:false});
    assert.deepEqual(timelineState(frames,1),{progress:50,split:50,latest:1,previous:true,next:true});
    assert.equal(timelineState(frames,0).previous,false);
    assert.equal(timelineState(frames,2).next,false);
    assert.equal(timelineState([{kind:'nowcast',time:3}],0).latest,-1);
});
