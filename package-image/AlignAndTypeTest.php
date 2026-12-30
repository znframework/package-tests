<?php namespace ZN\Image;

class AlignAndTypeTest extends \PHPUnit\Framework\TestCase
{
    public function testWatermarkPositions()
    {
        # The watermark is 20x10, the image is 100x50 and the margin is 5.
        $positions =
        [
            'center'       => [40, 20],
            'topleft'      => [5, 5],
            'topcenter'    => [40, 5],
            'topright'     => [75, 5],
            'middleleft'   => [5, 20],
            'middleright'  => [75, 20],
            'bottomleft'   => [5, 35],
            'bottomcenter' => [40, 35],
            'bottomright'  => [75, 35]
        ];

        foreach( $positions as $type => $expected )
        {
            $this->assertEquals($expected, array_values((array) WatermarkImageAligner::align($type, 20, 10, 100, 50, 5)), $type);
        }
    }

    public function testPNGQuality()
    {
        $path  = sys_get_temp_dir() . '/znpngquality.png';
        $image = imagecreatetruecolor(4, 3);

        foreach( [0, 5, 9, 10, 11, 90, 100] as $quality )
        {
            $this->assertTrue(ImageTypeCreator::create($image, $path, $quality), $quality);
            $this->assertSame('image/png', getimagesize($path)['mime'], $quality);

            unlink($path);
        }
    }

    public function testImageTypes()
    {
        $mimes = ['png' => 'image/png', 'gif' => 'image/gif', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'];

        foreach( $mimes as $extension => $mime )
        {
            $path  = sys_get_temp_dir() . '/znimagetype.' . $extension;
            $image = imagecreatetruecolor(4, 3);

            $this->assertTrue(ImageTypeCreator::create($image, $path, $extension === 'png' ? 90 : 50));
            $this->assertSame($mime, getimagesize($path)['mime']);
            $this->assertSame([4, 3], [imagesx($created = ImageTypeCreator::from($path)), imagesy($created)]);

            unlink($path);
        }
    }
}
